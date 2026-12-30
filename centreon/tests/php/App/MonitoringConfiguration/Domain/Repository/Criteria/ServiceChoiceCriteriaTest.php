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

namespace Tests\App\MonitoringConfiguration\Domain\Repository\Criteria;

use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Repository\Criteria\ServiceChoiceCriteria;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\TestCase;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class ServiceChoiceCriteriaTest extends TestCase
{
    public function testWithHostOrServiceNameRejectsAnEmptyValue(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ServiceChoiceCriteria::unscoped()->withHostOrServiceName('');
    }

    public function testWithHostOrServiceNameReturnsACopyKeepingTheActor(): void
    {
        $criteria = ServiceChoiceCriteria::forActor(TestActingUsers::restricted(7));

        $filtered = $criteria->withHostOrServiceName('0');

        self::assertNotSame($criteria, $filtered);
        self::assertNull($criteria->getHostOrServiceName());
        self::assertSame('0', $filtered->getHostOrServiceName());
        self::assertSame([7], $filtered->accessScope($this->scopeOf(...), AccessGroupId::class)->allowedIdValues());
    }

    public function testWithServiceIdsReturnsACopyKeepingTheActor(): void
    {
        $criteria = ServiceChoiceCriteria::forActor(TestActingUsers::restricted(7));
        $ids = new Collection([new ServiceId(3)], ServiceId::class);

        $filtered = $criteria->withServiceIds($ids);

        self::assertNull($criteria->getServiceIds());
        self::assertSame($ids, $filtered->getServiceIds());
        self::assertSame([7], $filtered->accessScope($this->scopeOf(...), AccessGroupId::class)->allowedIdValues());
    }

    public function testAnUnscopedCriteriaIsUnrestricted(): void
    {
        $scope = ServiceChoiceCriteria::unscoped()->accessScope(
            static fn (ActingUser $actor): never => self::fail('An unscoped criteria must not resolve any scope.'),
            AccessGroupId::class,
        );

        self::assertTrue($scope->isUnrestricted());
    }

    /**
     * @return AccessScope<AccessGroupId>
     */
    private function scopeOf(ActingUser $actor): AccessScope
    {
        return AccessScope::restrictedTo(AccessGroupId::class, [new AccessGroupId($actor->userId->value)]);
    }
}
