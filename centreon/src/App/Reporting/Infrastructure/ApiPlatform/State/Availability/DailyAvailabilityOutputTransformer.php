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
use App\Reporting\Domain\Model\Availability\StatusAvailability;
use App\Reporting\Infrastructure\ApiPlatform\Resource\Availability\DailyAvailabilityOutput;
use App\Reporting\Infrastructure\ApiPlatform\Resource\Availability\StatusAvailabilityOutput;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * A day as archived, in the time zone of the period.
 *
 * @phpstan-type DayToTransformTypeAlias = array{day: DailyArchive, timezone: \DateTimeZone}
 *
 * @implements TransformerInterface<DayToTransformTypeAlias, DailyAvailabilityOutput>
 */
final readonly class DailyAvailabilityOutputTransformer implements TransformerInterface
{
    use StatusOutputsTrait;

    /**
     * @param TransformerInterface<StatusAvailability, StatusAvailabilityOutput> $statusTransformer
     */
    public function __construct(
        #[Autowire(service: StatusAvailabilityOutputTransformer::class)]
        private TransformerInterface $statusTransformer,
    ) {
    }

    public function transform(mixed $from): DailyAvailabilityOutput
    {
        $day = $from['day'];
        $start = (new \DateTimeImmutable('@' . $day->start))->setTimezone($from['timezone']);
        $availability = Availability::asArchived($day->archive);

        return new DailyAvailabilityOutput(
            date: $start->format('Y-m-d'),
            start: $start,
            end: (new \DateTimeImmutable('@' . $day->end))->setTimezone($from['timezone']),
            statuses: $this->statusOutputs($availability),
            totalAlerts: $availability->totalAlerts,
        );
    }
}
