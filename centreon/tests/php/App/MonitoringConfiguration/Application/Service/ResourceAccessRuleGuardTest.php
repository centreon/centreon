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

namespace Tests\App\MonitoringConfiguration\Application\Service;

use App\MonitoringConfiguration\Application\Service\ResourceAccessRuleGuard;
use App\MonitoringConfiguration\Domain\Exception\ResourceAccessRuleNotFoundException;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class ResourceAccessRuleGuardTest extends TestCase
{
    private FakeResourceAccessRepository $resourceAccess;

    protected function setUp(): void
    {
        $this->resourceAccess = new FakeResourceAccessRepository();
        $this->resourceAccess->ruleIds = [20, 21];
        $this->resourceAccess->resourceAccessRuleScope = AccessScope::restrictedTo(AccessGroupId::class, [new AccessGroupId(20)]);
    }

    public function testARuleTheActorIsAMemberOfMayBeGiven(): void
    {
        $this->expectNotToPerformAssertions();

        $this->guard()->assertGiveable($this->ids(20), TestActingUsers::restricted(7), false);
    }

    public function testAUserWhoMayGiveEveryRuleGivesOneTheyAreNotAMemberOf(): void
    {
        $this->expectNotToPerformAssertions();

        $this->guard()->assertGiveable($this->ids(21), TestActingUsers::restricted(7), true);
    }

    /**
     * @return iterable<string, array{list<int>, bool, list<int>}>
     */
    public static function provideRefusals(): iterable
    {
        yield 'not a member' => [[20, 21], false, [21]];

        yield 'unknown, even for a user who may give every rule' => [[20, 99], true, [99]];
    }

    /**
     * @param list<int> $requested
     * @param list<int> $refused
     */
    #[DataProvider('provideRefusals')]
    public function testARuleTheActorMayNotGiveIsRefusedOnTheGivenField(array $requested, bool $mayGiveEveryRule, array $refused): void
    {
        try {
            $this->guard()->assertGiveable($this->ids(...$requested), TestActingUsers::restricted(7), $mayGiveEveryRule, 'resourceAccessRuleIdsToRemove');
            self::fail('A rule the actor may not give was accepted.');
        } catch (ResourceAccessRuleNotFoundException $exception) {
            self::assertSame(['resourceAccessRuleIdsToRemove' => $refused], $exception->criteria);
        }
    }

    private function guard(): ResourceAccessRuleGuard
    {
        return new ResourceAccessRuleGuard($this->resourceAccess, new AccessScopeResolver($this->resourceAccess));
    }

    /**
     * @return Collection<AccessGroupId>
     */
    private function ids(int ...$ids): Collection
    {
        return new Collection(array_map(static fn (int $id): AccessGroupId => new AccessGroupId($id), $ids), AccessGroupId::class);
    }
}
