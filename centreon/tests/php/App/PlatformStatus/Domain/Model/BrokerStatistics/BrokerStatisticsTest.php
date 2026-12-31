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

namespace Tests\App\PlatformStatus\Domain\Model\BrokerStatistics;

use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerEndpoint;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerModule;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerStatistics;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class BrokerStatisticsTest extends TestCase
{
    #[TestWith(['09:59:00', false])]
    #[TestWith(['10:15:00', false])]
    #[TestWith(['10:15:01', true])]
    public function testTheyAreOutdatedOnceSeveralCollectionsWereMissed(string $now, bool $expected): void
    {
        $statistics = new BrokerStatistics(
            version: null,
            measuredAt: new \DateTimeImmutable('2026-10-05T10:00:00+00:00'),
            endpoints: new Collection([], BrokerEndpoint::class),
            modules: new Collection([], BrokerModule::class),
        );

        self::assertSame($expected, $statistics->isOutdated(new \DateTimeImmutable("2026-10-05T{$now}+00:00")));
    }
}
