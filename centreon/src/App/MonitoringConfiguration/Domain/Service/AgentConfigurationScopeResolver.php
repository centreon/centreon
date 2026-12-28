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

namespace App\MonitoringConfiguration\Domain\Service;

use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AbstractConfigurationParameters;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Service\AccessScopeResolver;

final readonly class AgentConfigurationScopeResolver
{
    public function __construct(
        private AccessScopeResolver $accessScopes,
    ) {
    }

    /**
     * Without any active access group, no poller. With one, every poller unless a resource access names some.
     *
     * @return AccessScope<PollerId>
     */
    public function pollers(ActingUser $actor): AccessScope
    {
        if ($this->accessScopes->serviceAccessGroups($actor)->allowsNothing()) {
            return AccessScope::restrictedTo(PollerId::class, []);
        }

        return $this->accessScopes->pollers($actor);
    }

    /**
     * Only answers for the hosts of these parameters.
     *
     * @return AccessScope<HostId>
     */
    public function hosts(ActingUser $actor, AbstractConfigurationParameters $parameters): AccessScope
    {
        return $this->accessScopes->hosts($actor, $parameters->hostIds());
    }
}
