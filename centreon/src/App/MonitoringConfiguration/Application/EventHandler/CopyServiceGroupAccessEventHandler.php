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

use App\MonitoringConfiguration\Domain\Event\ServiceGroupDuplicated;
use App\Security\Domain\Repository\ResourceAccessRepository;
use App\Shared\Domain\Event\AsEventHandler;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * A copy joins every ACL resource holding its source, unless its source's rules give access to it on a Cloud platform,
 * through {@see LinkServiceGroupRulesEventHandler}.
 */
#[AsEventHandler]
final readonly class CopyServiceGroupAccessEventHandler
{
    public function __construct(
        private ResourceAccessRepository $resourceAccessRepository,
        #[Autowire(env: 'bool:default::IS_CLOUD_PLATFORM')]
        private bool $isCloudPlatform = false,
    ) {
    }

    public function __invoke(ServiceGroupDuplicated $event): void
    {
        if ($this->isCloudPlatform && count($event->resourceAccessRuleIds) > 0) {
            return;
        }

        $this->resourceAccessRepository->duplicateServiceGroupAccess($event->sourceId, $event->id);
    }
}
