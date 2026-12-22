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
 * What is reported on: a host, a service, or a group of them, whose members share their statuses.
 */
enum ResourceTypeEnum: string
{
    case Host = 'host';
    case Service = 'service';

    /**
     * The statuses of the resource, in the order of the legacy pages.
     *
     * @return non-empty-list<AvailabilityStatusEnum>
     */
    public function statuses(): array
    {
        return match ($this) {
            self::Host => [
                AvailabilityStatusEnum::Up,
                AvailabilityStatusEnum::Down,
                AvailabilityStatusEnum::Unreachable,
                AvailabilityStatusEnum::Downtime,
                AvailabilityStatusEnum::Undetermined,
            ],
            self::Service => [
                AvailabilityStatusEnum::Ok,
                AvailabilityStatusEnum::Warning,
                AvailabilityStatusEnum::Critical,
                AvailabilityStatusEnum::Unknown,
                AvailabilityStatusEnum::Downtime,
                AvailabilityStatusEnum::Undetermined,
            ],
        };
    }

    /**
     * The statuses checked outside a downtime: they make the known time and raise the alerts.
     *
     * @return non-empty-list<AvailabilityStatusEnum>
     */
    public function knownStatuses(): array
    {
        $known = array_values(array_filter(
            $this->statuses(),
            static fn (AvailabilityStatusEnum $status): bool => $status->isKnown(),
        ));
        Assert::notEmpty($known);

        return $known;
    }

    /**
     * The known status the resource is available in: the only one.
     */
    public function availableStatus(): AvailabilityStatusEnum
    {
        return match ($this) {
            self::Host => AvailabilityStatusEnum::Up,
            self::Service => AvailabilityStatusEnum::Ok,
        };
    }
}
