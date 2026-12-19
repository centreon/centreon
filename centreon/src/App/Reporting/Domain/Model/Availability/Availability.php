<?php

/*
 * Copyright 2005 - 2025 Centreon (https://www.centreon.com/)
 *
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 * https://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 *
 * For more information : contact@centreon.com
 *
 */

declare(strict_types=1);

namespace App\Reporting\Domain\Model\Availability;

use App\Reporting\Domain\Model\Period\ReportingDuration;
use App\Shared\Domain\Collection;
use Webmozart\Assert\Assert;

/**
 * The time a resource, or the average member of a group, spent in each of its statuses over a period, with the
 * alerts raised. Computed as the legacy Reporting > Availability pages did.
 */
final readonly class Availability
{
    /**
     * @param Collection<StatusAvailability> $statuses every status of the type, in its order
     */
    private function __construct(
        public ResourceTypeEnum $type,
        public Collection $statuses,
        public int $totalAlerts,
    ) {
    }

    /**
     * The availability of one resource over a reporting period.
     *
     * The time of the reporting days the archive does not account for, such as days without any archived row, is
     * undetermined. When the period holds no reporting day, its whole time is undetermined.
     */
    public static function overPeriod(ArchiveTotals $archive, ReportingDuration $duration): self
    {
        $type = $archive->type;
        $durations = [];
        foreach ($type->statuses() as $status) {
            $durations[$status->value] = $duration->reported > 0 ? $archive->duration($status) : 0.0;
        }

        $undetermined = AvailabilityStatusEnum::Undetermined->value;
        if ($duration->reported > 0) {
            // The legacy pages let the undetermined time go negative when the archive held more than the reporting
            // hours, after they were shortened: none here.
            $accounted = $archive->knownDuration() + $archive->duration(AvailabilityStatusEnum::Downtime);
            $durations[$undetermined] = max(0.0, $duration->reported - $accounted);
        } else {
            $durations[$undetermined] = (float) $duration->total;
        }

        return self::build($type, $durations, self::alertsOf($archive));
    }

    /**
     * The availability of one day as archived: its undetermined time is the archived one.
     */
    public static function asArchived(ArchiveTotals $archive): self
    {
        $durations = [];
        foreach ($archive->type->statuses() as $status) {
            $durations[$status->value] = $archive->duration($status);
        }

        return self::build($archive->type, $durations, self::alertsOf($archive));
    }

    /**
     * The availability of the average member of a group: each status lasts the average of the members' times, and
     * the alerts add up. A group without any member is undetermined for the whole period, as on the legacy pages.
     *
     * @param Collection<Availability> $members
     */
    public static function averageOf(ResourceTypeEnum $type, Collection $members, ReportingDuration $duration): self
    {
        $count = \count($members);
        $durations = [];
        $alerts = [];
        foreach ($type->statuses() as $status) {
            $durations[$status->value] = 0.0;
            if ($status->isKnown()) {
                $alerts[$status->value] = 0;
            }
        }

        if ($count === 0) {
            $durations[AvailabilityStatusEnum::Undetermined->value] = (float) ($duration->reported > 0 ? $duration->reported : $duration->total);

            return self::build($type, $durations, $alerts);
        }

        foreach ($members as $member) {
            Assert::same($member->type, $type, 'Every member of a group is of the type of the group.');
            foreach ($member->statuses as $statusAvailability) {
                $status = $statusAvailability->status;
                $durations[$status->value] += $statusAvailability->duration / $count;
                if ($statusAvailability->alerts !== null) {
                    $alerts[$status->value] += $statusAvailability->alerts;
                }
            }
        }

        return self::build($type, $durations, $alerts);
    }

    public function status(AvailabilityStatusEnum $status): StatusAvailability
    {
        foreach ($this->statuses as $statusAvailability) {
            if ($statusAvailability->status === $status) {
                return $statusAvailability;
            }
        }

        throw new \InvalidArgumentException(sprintf('A %s has no "%s" status.', $this->type->value, $status->value));
    }

    public function totalDuration(): float
    {
        return array_sum(array_map(
            static fn (StatusAvailability $status): float => $status->duration,
            $this->statuses->toArray(),
        ));
    }

    /**
     * @return array<value-of<AvailabilityStatusEnum>, int>
     */
    private static function alertsOf(ArchiveTotals $archive): array
    {
        $alerts = [];
        foreach ($archive->type->knownStatuses() as $status) {
            $alerts[$status->value] = $archive->alerts($status);
        }

        return $alerts;
    }

    /**
     * @param array<value-of<AvailabilityStatusEnum>, float> $durations every status of the type
     * @param array<value-of<AvailabilityStatusEnum>, int> $alerts every known status of the type
     */
    private static function build(ResourceTypeEnum $type, array $durations, array $alerts): self
    {
        $total = array_sum($durations);
        $known = 0.0;
        foreach ($type->knownStatuses() as $status) {
            $known += $durations[$status->value];
        }

        $statuses = [];
        foreach ($type->statuses() as $status) {
            $duration = $durations[$status->value];
            $statuses[] = new StatusAvailability(
                status: $status,
                duration: $duration,
                percentage: $total > 0 ? round($duration / $total * 100, 2) : 0.0,
                percentageOfKnownTime: $status->isKnown() ? ($known > 0 ? round($duration / $known * 100, 2) : 0.0) : null,
                alerts: $status->isKnown() ? $alerts[$status->value] : null,
            );
        }

        return new self($type, new Collection($statuses, StatusAvailability::class), array_sum($alerts));
    }
}
