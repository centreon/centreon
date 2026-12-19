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

namespace Tests\App\Monitoring\Domain\Model\HostGroupHealth;

use App\Monitoring\Domain\Model\HostGroupHealth\HostGroupHealth;
use App\Monitoring\Domain\Model\HostGroupHealth\HostHealth;
use App\Monitoring\Domain\Model\HostGroupHealth\HostStatusEnum;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceCounts;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupId;
use PHPUnit\Framework\TestCase;
use Webmozart\Assert\InvalidArgumentException;

final class HostGroupHealthTest extends TestCase
{
    public function testItMayListFewerHostsThanItHas(): void
    {
        $health = new HostGroupHealth(new HostGroupId(3), 'Linux', totalHosts: 40, hosts: [$this->host()]);

        self::assertSame(3, $health->hostGroupId->value);
        self::assertSame(40, $health->totalHosts);
        self::assertCount(1, $health->hosts);
    }

    public function testAGroupWithoutVisibleHostListsNone(): void
    {
        self::assertSame([], (new HostGroupHealth(new HostGroupId(3), 'Linux', totalHosts: 0, hosts: []))->hosts);
    }

    public function testItCannotListMoreHostsThanItHas(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new HostGroupHealth(new HostGroupId(3), 'Linux', totalHosts: 0, hosts: [$this->host()]);
    }

    public function testItRejectsAnEmptyName(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new HostGroupHealth(new HostGroupId(3), '', totalHosts: 0, hosts: []);
    }

    private function host(): HostHealth
    {
        return new HostHealth(new HostId(1), 'web-01', HostStatusEnum::Up, false, false, ServiceCounts::none(), []);
    }
}
