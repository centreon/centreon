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

namespace App\MonitoringConfiguration\Application\EventHandler;

use App\MonitoringConfiguration\Application\Service\ServiceGroupRulesLinker;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupCreated;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupDuplicated;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupUpdated;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Event\AsEventHandler;

/**
 * Runs in the transaction of the change, so the group and its datasets are stored or rolled back together.
 */
#[AsEventHandler]
final readonly class LinkServiceGroupRulesEventHandler
{
    public function __construct(
        private ServiceGroupRulesLinker $linker,
    ) {
    }

    public function __invoke(ServiceGroupCreated|ServiceGroupUpdated|ServiceGroupDuplicated $event): void
    {
        if ($event instanceof ServiceGroupCreated) {
            $this->linker->linkNewGroup($event->id, $event->resourceAccessRuleIds);

            return;
        }

        if ($event instanceof ServiceGroupDuplicated && count($event->resourceAccessRuleIds) === 0) {
            return;
        }

        $ruleIds = $event instanceof ServiceGroupUpdated ? $event->newResourceAccessRuleIds : $event->resourceAccessRuleIds;
        if ($ruleIds instanceof Collection) {
            $this->linker->link($event->id, $ruleIds);
        }
    }
}
