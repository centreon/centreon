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
use App\Reporting\Domain\Repository\Criteria\ReportedResourceCriteria;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Aggregate\UserId;
use App\Shared\Domain\Repository\Pagination;
use PHPUnit\Framework\TestCase;

final class ReportedResourceCriteriaTest extends TestCase
{
    public function testItFiltersByNameAndPages(): void
    {
        $criteria = ReportedResourceCriteria::forActor(new ActingUser(new UserId(1), false));

        $filtered = $criteria->withName('db')->withPagination(new Pagination(1, 20));

        self::assertNull($criteria->getName());
        self::assertNull($criteria->getPagination());
        self::assertSame('db', $filtered->getName());
        self::assertSame(20, $filtered->getPagination()?->itemsPerPage);
    }

    public function testItResolvesTheScopeOfItsActor(): void
    {
        $actor = new ActingUser(new UserId(1), true);

        $scope = ReportedResourceCriteria::forActor($actor)->accessScope(
            static fn (ActingUser $user): AccessScope => $user->hasUnrestrictedResourceAccess()
                ? AccessScope::unrestricted(HostGroupId::class)
                : AccessScope::restrictedTo(HostGroupId::class, []),
        );

        self::assertTrue($scope->isUnrestricted());
    }

    public function testItRefusesAnEmptyName(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ReportedResourceCriteria::forActor(new ActingUser(new UserId(1), false))->withName('');
    }
}
