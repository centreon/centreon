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

namespace Tests\App\Reporting\Domain\Model\Availability;

use App\Reporting\Domain\Model\Availability\AvailabilityStatusEnum;
use App\Reporting\Domain\Model\Availability\ResourceTypeEnum;
use PHPUnit\Framework\TestCase;

final class ResourceTypeEnumTest extends TestCase
{
    public function testAHostHasTheStatusesOfTheLegacyHostPageInItsOrder(): void
    {
        self::assertSame(
            ['up', 'down', 'unreachable', 'downtime', 'undetermined'],
            array_map(static fn (AvailabilityStatusEnum $status): string => $status->value, ResourceTypeEnum::Host->statuses()),
        );
        self::assertSame(
            ['up', 'down', 'unreachable'],
            array_map(static fn (AvailabilityStatusEnum $status): string => $status->value, ResourceTypeEnum::Host->knownStatuses()),
        );
    }

    public function testAServiceHasTheStatusesOfTheLegacyServicePageInItsOrder(): void
    {
        self::assertSame(
            ['ok', 'warning', 'critical', 'unknown', 'downtime', 'undetermined'],
            array_map(static fn (AvailabilityStatusEnum $status): string => $status->value, ResourceTypeEnum::Service->statuses()),
        );
        self::assertSame(
            ['ok', 'warning', 'critical', 'unknown'],
            array_map(static fn (AvailabilityStatusEnum $status): string => $status->value, ResourceTypeEnum::Service->knownStatuses()),
        );
    }

    public function testTheDowntimeAndUndeterminedStatusesAreNotKnown(): void
    {
        self::assertFalse(AvailabilityStatusEnum::Downtime->isKnown());
        self::assertFalse(AvailabilityStatusEnum::Undetermined->isKnown());
        self::assertTrue(AvailabilityStatusEnum::Unreachable->isKnown());
    }
}
