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

namespace App\Security\Infrastructure\ApiPlatform\Resource\AccessRulesReload;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\Security\Domain\Security\AccessRulesReloadPermissionEnum;
use App\Security\Infrastructure\ApiPlatform\State\AccessRulesReload\ListConnectedUsersProvider;
use App\Security\Infrastructure\ApiPlatform\State\AccessRulesReload\ReloadAccessRulesProcessor;

#[ApiResource(
    shortName: 'AccessRulesReload',
    operations: [
        new GetCollection(
            uriTemplate: '/administration/access_rules_reload/users',
            paginationEnabled: false,
            normalizationContext: ['skip_null_values' => false],
            provider: ListConnectedUsersProvider::class,
            openapi: new Model\Operation(
                summary: 'List the connected users the access rules apply to',
                description: 'By name, one member per user whatever their number of sessions. Administrators are left out: '
                    . 'they see everything whatever the access rules.',
            ),
            security: '
                is_granted("' . AccessRulesReloadPermissionEnum::CanRead->value . '") or
                is_granted("' . AccessRulesReloadPermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to list the connected users',
        ),
        new Post(
            uriTemplate: '/administration/access_rules_reload',
            input: ReloadAccessRulesInput::class,
            output: false,
            // an absent or misspelled `user_ids` must not reload everyone
            denormalizationContext: ['allow_extra_attributes' => false, 'require_all_properties' => true],
            status: 204,
            processor: ReloadAccessRulesProcessor::class,
            openapi: new Model\Operation(
                summary: 'Reload the access rules',
                description: 'Has the visible resources of every access rule computed again in the background, within a '
                    . 'minute, and the sessions of the users load their rights again at their next page.',
                responses: [
                    204 => new Model\Response('Reload requested'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to reload the access rules'),
                    422 => new Model\Response('Invalid input'),
                ],
            ),
            security: 'is_granted("' . AccessRulesReloadPermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to reload the access rules',
        ),
    ],
)]
final readonly class ConnectedUserResource
{
    public function __construct(
        #[ApiProperty(identifier: false)]
        public int $id,
        public string $name,
        public int $sessionsCount,
        #[ApiProperty(description: 'When the user last contacted the server; null when unknown')]
        public ?\DateTimeImmutable $lastActivity,
        #[ApiProperty(description: 'Whether a reload was requested that no session of the user has taken into account yet')]
        public bool $isReloadPending,
    ) {
    }
}
