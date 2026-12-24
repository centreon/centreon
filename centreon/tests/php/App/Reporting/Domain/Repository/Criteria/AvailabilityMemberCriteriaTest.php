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

namespace Tests\App\Reporting\Domain\Repository\Criteria;

use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupId;
use App\Reporting\Domain\Model\Availability\AvailabilityStatusEnum;
use App\Reporting\Domain\Model\Availability\ResourceTypeEnum;
use App\Reporting\Domain\Model\Period\ArchiveWindow;
use App\Reporting\Domain\Model\Period\TimeRange;
use App\Reporting\Domain\Repository\Criteria\AvailabilityMemberCriteria;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Aggregate\UserId;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\SortDirectionEnum;
use PHPUnit\Framework\TestCase;

final class AvailabilityMemberCriteriaTest extends TestCase
{
    public function testHostsSortOnTheirNameTheirAvailabilityTheirStatusesAndTheirAlerts(): void
    {
        self::assertSame(
            ['name', 'availability', 'up', 'down', 'unreachable', 'downtime', 'undetermined', 'total_alerts'],
            array_keys($this->criteria(ResourceTypeEnum::Host)->getFieldMapping()),
        );
    }

    public function testServicesAlsoSortOnTheNameOfTheirHost(): void
    {
        self::assertSame(
            ['name', 'host.name', 'availability', 'ok', 'warning', 'critical', 'unknown', 'downtime', 'undetermined', 'total_alerts'],
            array_keys($this->criteria(ResourceTypeEnum::Service)->getFieldMapping()),
        );
    }

    public function testItKeepsItsFiltersSortAndPageApart(): void
    {
        $criteria = $this->criteria(ResourceTypeEnum::Host);

        $filtered = $criteria->withName('web')->withSort('down', 'DESC')->withPagination(new Pagination(2, 10));

        self::assertNull($criteria->getName());
        self::assertSame('web', $filtered->getName());
        self::assertSame(['down' => SortDirectionEnum::DESC], $filtered->getSort());
        self::assertSame(10, $filtered->getPagination()?->getOffset());
        self::assertSame(ResourceTypeEnum::Host, $filtered->type);
    }

    public function testItRefusesAnEmptyName(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->criteria(ResourceTypeEnum::Host)->withName('');
    }

    public function testItResolvesTheScopeOfItsActor(): void
    {
        $actor = new ActingUser(new UserId(7), false);
        $criteria = AvailabilityMemberCriteria::forActor(ResourceTypeEnum::Host, $actor, $this->window());

        $scope = $criteria->accessScope(static fn (ActingUser $user): AccessScope => AccessScope::restrictedTo(
            HostGroupId::class,
            $user === $actor ? [new HostGroupId(3)] : [],
        ));

        self::assertSame([3], $scope->allowedIdValues());
    }

    public function testASortFieldNamesAStatusOrNot(): void
    {
        self::assertSame(AvailabilityStatusEnum::Undetermined, AvailabilityMemberCriteria::statusOf('undetermined'));
        self::assertNull(AvailabilityMemberCriteria::statusOf('name'));
    }

    private function criteria(ResourceTypeEnum $type): AvailabilityMemberCriteria
    {
        return AvailabilityMemberCriteria::forActor($type, new ActingUser(new UserId(1), true), $this->window());
    }

    private function window(): ArchiveWindow
    {
        return new ArchiveWindow(0, 86_400, new Collection([new TimeRange(0, 86_400)], TimeRange::class));
    }
}
