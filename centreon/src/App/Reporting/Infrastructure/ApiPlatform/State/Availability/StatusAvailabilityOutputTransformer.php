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

use App\Reporting\Domain\Model\Availability\StatusAvailability;
use App\Reporting\Infrastructure\ApiPlatform\Resource\Availability\StatusAvailabilityOutput;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * A duration is rounded to the second: the one of a set of resources is an average.
 *
 * @implements TransformerInterface<StatusAvailability, StatusAvailabilityOutput>
 */
final readonly class StatusAvailabilityOutputTransformer implements TransformerInterface
{
    public function transform(mixed $from): StatusAvailabilityOutput
    {
        return new StatusAvailabilityOutput(
            status: $from->status->value,
            duration: (int) round($from->duration),
            percentage: $from->percentage,
            percentageOfKnownTime: $from->percentageOfKnownTime,
            alerts: $from->alerts,
        );
    }
}
