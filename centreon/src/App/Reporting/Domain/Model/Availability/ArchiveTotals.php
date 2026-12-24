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

use Webmozart\Assert\Assert;

/**
 * What the reporting cron archived for one resource over some days: the time spent in each status, in seconds, and
 * the alerts each known status raised. The undetermined time is the one archived, before the reporting period adds
 * the days the archive misses.
 *
 * The durations of a group are averages, hence floats.
 */
final readonly class ArchiveTotals
{
    /**
     * @param array<value-of<AvailabilityStatusEnum>, float> $durations every status of the type
     * @param array<value-of<AvailabilityStatusEnum>, int> $alerts every known status of the type
     */
    private function __construct(
        public ResourceTypeEnum $type,
        private array $durations,
        private array $alerts,
    ) {
    }

    /**
     * Nothing archived.
     */
    public static function none(ResourceTypeEnum $type): self
    {
        return self::of($type, [], []);
    }

    /**
     * @param array<string, int|float> $durations by status value; a missing status spent no time
     * @param array<string, int> $alerts by known status value; a missing status raised no alert
     */
    public static function of(ResourceTypeEnum $type, array $durations, array $alerts): self
    {
        $statuses = array_map(static fn (AvailabilityStatusEnum $status): string => $status->value, $type->statuses());
        $knownStatuses = array_map(static fn (AvailabilityStatusEnum $status): string => $status->value, $type->knownStatuses());
        foreach (array_keys($durations) as $status) {
            Assert::oneOf($status, $statuses, 'No %s status for a ' . $type->value . ': expected one of %2$s.');
        }
        foreach (array_keys($alerts) as $status) {
            Assert::oneOf($status, $knownStatuses, 'No alert of the %s status for a ' . $type->value . ': expected one of %2$s.');
        }

        $allDurations = [];
        foreach ($type->statuses() as $status) {
            $duration = (float) ($durations[$status->value] ?? 0);
            Assert::greaterThanEq($duration, 0, 'A duration cannot be negative, got %s.');
            $allDurations[$status->value] = $duration;
        }
        $allAlerts = [];
        foreach ($type->knownStatuses() as $status) {
            $count = $alerts[$status->value] ?? 0;
            Assert::greaterThanEq($count, 0, 'An alert count cannot be negative, got %s.');
            $allAlerts[$status->value] = $count;
        }

        return new self($type, $allDurations, $allAlerts);
    }

    public function duration(AvailabilityStatusEnum $status): float
    {
        return $this->durations[$this->assertOfType($status)->value];
    }

    /**
     * @return int 0 for a status that raises no alert
     */
    public function alerts(AvailabilityStatusEnum $status): int
    {
        return $this->alerts[$this->assertOfType($status)->value] ?? 0;
    }

    /**
     * The time spent in the known statuses.
     */
    public function knownDuration(): float
    {
        return array_sum(array_map($this->duration(...), $this->type->knownStatuses()));
    }

    /**
     * The archived time, undetermined time included.
     */
    public function totalDuration(): float
    {
        return array_sum($this->durations);
    }

    private function assertOfType(AvailabilityStatusEnum $status): AvailabilityStatusEnum
    {
        Assert::inArray($status, $this->type->statuses(), 'A ' . $this->type->value . ' has no such status.');

        return $status;
    }
}
