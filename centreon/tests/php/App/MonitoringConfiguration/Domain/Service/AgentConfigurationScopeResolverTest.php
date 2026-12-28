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

namespace Tests\App\MonitoringConfiguration\Domain\Service;

use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Service\AgentConfigurationScopeResolver;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\TestCase;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class AgentConfigurationScopeResolverTest extends TestCase
{
    private FakeResourceAccessRepository $resourceAccess;

    private AgentConfigurationScopeResolver $scopes;

    protected function setUp(): void
    {
        $this->resourceAccess = new FakeResourceAccessRepository();
        $this->scopes = new AgentConfigurationScopeResolver(new AccessScopeResolver($this->resourceAccess));
    }

    public function testAUserWithoutActiveAccessGroupReachesNoPoller(): void
    {
        $this->resourceAccess->pollerScope = AccessScope::unrestricted(PollerId::class);

        self::assertTrue($this->scopes->pollers(TestActingUsers::restricted(7))->allowsNothing());
        self::assertTrue($this->scopes->pollers(TestActingUsers::unrestricted())->isUnrestricted());
    }

    public function testAnActiveAccessGroupGivesItsPollers(): void
    {
        $this->resourceAccess->activeAccessGroupIds = new Collection([new AccessGroupId(1)], AccessGroupId::class);
        $this->resourceAccess->pollerScope = AccessScope::unrestricted(PollerId::class);
        self::assertTrue($this->scopes->pollers(TestActingUsers::restricted(7))->isUnrestricted());

        $this->resourceAccess->pollerScope = AccessScope::restrictedTo(PollerId::class, [new PollerId(2)]);
        self::assertSame([2], $this->scopes->pollers(TestActingUsers::restricted(7))->allowedIdValues());
    }
}
