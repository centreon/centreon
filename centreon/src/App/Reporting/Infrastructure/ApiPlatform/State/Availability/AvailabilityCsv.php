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

namespace App\Reporting\Infrastructure\ApiPlatform\State\Availability;

use App\Reporting\Domain\Model\Availability\Availability;
use App\Reporting\Domain\Model\Availability\DailyArchive;
use App\Reporting\Domain\Model\Availability\ResourceTypeEnum;
use App\Shared\Domain\Collection;
use Webmozart\Assert\Assert;

/**
 * Writes a report as the legacy pages exported it, in sections separated by an empty line: the resource and the
 * period, its availability, its members, then its days. Separated by semicolons, the legacy separator; durations
 * in seconds, dates in ISO-8601, headers in English.
 *
 * A text a spreadsheet would read as a formula is quoted out: a name is configuration data.
 */
final class AvailabilityCsv
{
    private const SEPARATOR = ';';

    /** @var list<list<string|int|float|null>> */
    private array $rows = [];

    /**
     * @param list<string> $subjectHeaders the columns naming the resource, e.g. "Host", "Service"
     * @param list<string> $subjectNames
     */
    public function __construct(array $subjectHeaders, array $subjectNames, ReportingRequest $request)
    {
        $period = $request->period;
        $this->rows[] = [...$subjectHeaders, 'Start', 'End', 'Reported duration (s)'];
        $this->rows[] = [
            ...array_map($this->text(...), $subjectNames),
            $period->start->format(\DATE_ATOM),
            $period->end->format(\DATE_ATOM),
            $request->duration->reported,
        ];
    }

    public function addAvailability(Availability $availability): self
    {
        $this->rows[] = [];
        $this->rows[] = ['Status', 'Duration (s)', 'Percentage', 'Percentage of known time', 'Alerts'];
        foreach ($availability->statuses as $status) {
            $this->rows[] = [
                $status->status->value,
                $this->seconds($status->duration),
                $status->percentage,
                $status->percentageOfKnownTime,
                $status->alerts,
            ];
        }
        $this->rows[] = ['Total', $this->seconds($availability->totalDuration()), null, null, $availability->totalAlerts];

        return $this;
    }

    /**
     * @param list<string> $memberHeaders the columns naming a member
     * @param list<array{names: list<string>, availability: Availability}> $members
     */
    public function addMembers(ResourceTypeEnum $type, array $memberHeaders, array $members): self
    {
        $this->rows[] = [];
        $this->rows[] = [...$memberHeaders, ...$this->statusHeaders($type), 'Total alerts'];
        foreach ($members as $member) {
            $this->rows[] = [
                ...array_map($this->text(...), $member['names']),
                ...$this->statusValues($member['availability']),
                $member['availability']->totalAlerts,
            ];
        }

        return $this;
    }

    /**
     * @param Collection<DailyArchive> $days
     */
    public function addDays(ResourceTypeEnum $type, Collection $days, \DateTimeZone $timezone): self
    {
        $this->rows[] = [];
        $this->rows[] = ['Day', 'Duration (s)', ...$this->statusHeaders($type), 'Total alerts'];
        foreach ($days as $day) {
            $availability = Availability::asArchived($day->archive);
            $this->rows[] = [
                (new \DateTimeImmutable('@' . $day->start))->setTimezone($timezone)->format('Y-m-d'),
                $this->seconds($availability->totalDuration()),
                ...$this->statusValues($availability),
                $availability->totalAlerts,
            ];
        }

        return $this;
    }

    public function toString(): string
    {
        $stream = fopen('php://temp', 'r+');
        Assert::resource($stream);
        foreach ($this->rows as $row) {
            fputcsv($stream, $row, self::SEPARATOR, '"', '');
        }
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);
        Assert::string($csv);

        return $csv;
    }

    /**
     * @return list<string>
     */
    private function statusHeaders(ResourceTypeEnum $type): array
    {
        $headers = [];
        foreach ($type->statuses() as $status) {
            $label = ucfirst($status->value);
            $headers[] = "{$label} (s)";
            $headers[] = "{$label} %";
            if ($status->isKnown()) {
                $headers[] = "{$label} % of known time";
                $headers[] = "{$label} alerts";
            }
        }

        return $headers;
    }

    /**
     * @return list<int|float|null>
     */
    private function statusValues(Availability $availability): array
    {
        $values = [];
        foreach ($availability->statuses as $status) {
            $values[] = $this->seconds($status->duration);
            $values[] = $status->percentage;
            if ($status->status->isKnown()) {
                $values[] = $status->percentageOfKnownTime;
                $values[] = $status->alerts;
            }
        }

        return $values;
    }

    private function seconds(float $duration): int
    {
        return (int) round($duration);
    }

    private function text(string $text): string
    {
        return preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'" . $text : $text;
    }
}
