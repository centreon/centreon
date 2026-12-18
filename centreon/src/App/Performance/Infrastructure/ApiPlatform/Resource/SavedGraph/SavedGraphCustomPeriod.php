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

namespace App\Performance\Infrastructure\ApiPlatform\Resource\SavedGraph;

use ApiPlatform\Metadata\ApiProperty;
use App\Performance\Domain\Model\TimeWindow;
use App\Performance\Infrastructure\ApiPlatform\State\QueryTimeWindow;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The fixed range of dates a saved graph shows, for a graph saved on a custom or zoomed period. The dates stay
 * strings here, checked against a pattern; SavedGraphInput turns them into a TimeWindow and reports an impossible
 * range on its field.
 *
 * Its fields are nullable with a NotNull constraint so that a missing one is a 422 on its own path, not a
 * deserialization error.
 */
final class SavedGraphCustomPeriod
{
    public function __construct(
        #[ApiProperty(openapiContext: ['example' => '2026-12-10T08:00:00+00:00'])]
        #[Assert\NotNull]
        #[Assert\Regex(QueryTimeWindow::DATE_TIME_PATTERN, message: 'The start must be an ISO 8601 date and time.')]
        public ?string $start = null,

        #[ApiProperty(openapiContext: ['example' => '2026-12-10T20:00:00+00:00'])]
        #[Assert\NotNull]
        #[Assert\Regex(QueryTimeWindow::DATE_TIME_PATTERN, message: 'The end must be an ISO 8601 date and time.')]
        public ?string $end = null,
    ) {
    }

    /**
     * Null for a graph that shows a relative period, or the default one.
     */
    public static function fromModel(?TimeWindow $period): ?self
    {
        if (! $period instanceof TimeWindow) {
            return null;
        }

        // in UTC, whatever offset the range was sent with: the same once saved as once read back
        $utc = new \DateTimeZone('UTC');

        return new self(
            $period->start->setTimezone($utc)->format(\DateTimeInterface::ATOM),
            $period->end->setTimezone($utc)->format(\DateTimeInterface::ATOM),
        );
    }
}
