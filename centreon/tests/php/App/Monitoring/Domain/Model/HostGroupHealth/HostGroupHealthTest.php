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

use App\Monitoring\Domain\Model\HostGroupHealth\HostColorEnum;
use App\Monitoring\Domain\Model\HostGroupHealth\HostCounts;
use App\Monitoring\Domain\Model\HostGroupHealth\HostGroupHealth;
use App\Monitoring\Domain\Model\HostGroupHealth\HostGroupId;
use App\Monitoring\Domain\Model\HostGroupHealth\HostHealth;
use App\Monitoring\Domain\Model\HostGroupHealth\HostId;
use App\Monitoring\Domain\Model\HostGroupHealth\HostStatusEnum;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceCounts;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceProblem;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\TestCase;
use Webmozart\Assert\InvalidArgumentException;

final class HostGroupHealthTest extends TestCase
{
    public function testItMayListFewerHostsThanItCounts(): void
    {
        $health = new HostGroupHealth(new HostGroupId(3), 'Linux', $this->counts(okCount: 40), $this->hosts($this->host()), 2);

        self::assertSame(3, $health->hostGroupId->value);
        self::assertSame(2, $health->hostsOnStoppedPoller);
        self::assertSame(40, $health->totalHosts());
        self::assertCount(1, $health->hosts);
    }

    public function testAGroupWithoutVisibleHostListsNone(): void
    {
        $health = new HostGroupHealth(new HostGroupId(3), 'Linux', HostCounts::none(), $this->hosts(), 0);

        self::assertSame(0, $health->totalHosts());
        self::assertCount(0, $health->hosts);
    }

    public function testItCannotListMoreHostsThanItCounts(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new HostGroupHealth(new HostGroupId(3), 'Linux', HostCounts::none(), $this->hosts($this->host()), 0);
    }

    public function testItRejectsAnEmptyName(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new HostGroupHealth(new HostGroupId(3), '', HostCounts::none(), $this->hosts(), 0);
    }

    public function testItCannotHaveMoreHostsOnAStoppedPollerThanItCounts(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new HostGroupHealth(new HostGroupId(3), 'Linux', $this->counts(okCount: 1), $this->hosts(), 2);
    }

    private function counts(int $okCount): HostCounts
    {
        return new HostCounts(critical: 0, warning: 0, unknown: 0, pending: 0, okCount: $okCount);
    }

    /**
     * @return Collection<HostHealth>
     */
    private function hosts(HostHealth ...$hosts): Collection
    {
        return new Collection(array_values($hosts), HostHealth::class);
    }

    private function host(): HostHealth
    {
        return new HostHealth(
            new HostId(1),
            'web-01',
            HostStatusEnum::Up,
            false,
            false,
            ServiceCounts::none(),
            new Collection([], ServiceProblem::class),
            HostColorEnum::Ok,
            false,
            0,
            true,
        );
    }
}
