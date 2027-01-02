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

namespace Tests\App\Security\Domain\Aggregate\AccessOverview;

use App\Security\Domain\Aggregate\AccessOverview\AccessOverview;
use App\Security\Domain\Aggregate\AccessOverview\AccessRuleOverview;
use App\Security\Domain\Aggregate\AccessOverview\GrantedRights;
use App\Security\Domain\Aggregate\AccessOverview\PlatformUser;
use App\Security\Domain\Aggregate\AccessOverview\SensitiveRightEnum;
use App\Security\Domain\Aggregate\UserId;
use PHPUnit\Framework\TestCase;

final class AccessOverviewTest extends TestCase
{
    public function testItSortsTheUsersByWhatLimitsThem(): void
    {
        $overview = $this->overview([]);

        self::assertSame(['root'], array_column($overview->administrators()->toArray(), 'name'));
        self::assertSame(['alice', 'bob'], array_column($overview->restrictedUsers()->toArray(), 'name'));
        self::assertSame(['emma'], array_column($overview->usersWithoutRule()->toArray(), 'name'));
    }

    public function testItCountsTheUsersOfARuleWithoutTheAdministrators(): void
    {
        self::assertSame(2, $this->overview([])->countUsersOf($this->rule(1, new GrantedRights())));
        self::assertSame(1, $this->overview([])->countUsersOf($this->rule(2, new GrantedRights())));
    }

    public function testItCountsAUserOnceWhateverTheNumberOfRulesThatGiveARight(): void
    {
        $writesHosts = new GrantedRights([60101 => true]);
        $overview = $this->overview([
            $this->rule(1, $writesHosts),
            $this->rule(2, $writesHosts),
            $this->rule(3, new GrantedRights([60101 => false])),
            $this->rule(4, $writesHosts, isActivated: false),
        ]);

        self::assertSame(2, $overview->countUsersWith(SensitiveRightEnum::ChangeConfiguration));
        self::assertCount(2, $overview->rulesGiving(SensitiveRightEnum::ChangeConfiguration)->toArray());
        self::assertSame(0, $overview->countUsersWith(SensitiveRightEnum::DeployConfiguration));
    }

    /**
     * @param list<AccessRuleOverview> $rules
     */
    private function overview(array $rules): AccessOverview
    {
        return new AccessOverview(
            [
                new PlatformUser(new UserId(1), 'root', true, [1]),
                new PlatformUser(new UserId(2), 'alice', false, [1, 2]),
                new PlatformUser(new UserId(3), 'bob', false, [1]),
                new PlatformUser(new UserId(4), 'emma', false, []),
            ],
            $rules,
            [],
            0,
            null,
        );
    }

    private function rule(int $id, GrantedRights $rights, bool $isActivated = true): AccessRuleOverview
    {
        return new AccessRuleOverview($id, "rule {$id}", '', $isActivated, $rights, 0);
    }
}
