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

namespace App\Security\Infrastructure\ApiPlatform\Resource\ActionAccess;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\NotExposed;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\Security\Domain\Aggregate\AccessActionEnum;
use App\Security\Domain\Security\ActionAccessPermissionEnum;
use App\Security\Infrastructure\ApiPlatform\Resource\LinkedAccessGroup\LinkedAccessGroupOutput;
use App\Security\Infrastructure\ApiPlatform\State\ActionAccess\CreateActionAccessProcessor;
use App\Security\Infrastructure\ApiPlatform\State\ActionAccess\DeleteActionAccessProcessor;
use App\Security\Infrastructure\ApiPlatform\State\ActionAccess\GetActionAccessProvider;
use App\Security\Infrastructure\ApiPlatform\State\ActionAccess\ListAccessActionsProvider;
use App\Security\Infrastructure\ApiPlatform\State\ActionAccess\ListActionAccessesProvider;
use App\Security\Infrastructure\ApiPlatform\State\ActionAccess\PatchActionAccessProcessor;
use App\Security\Infrastructure\ApiPlatform\State\LinkedAccessGroup\ListLinkedAccessGroupChoicesProvider;

/**
 * An entry of Administration > ACL > Actions Access. Reading takes at least the read-only right on this page, writing
 * takes the read-write one.
 */
#[ApiResource(
    shortName: 'ActionAccess',
    operations: [
        new GetCollection(
            uriTemplate: '/administration/action_accesses',
            itemUriTemplate: '/administration/action_accesses/{id}',
            output: ActionAccessListItemOutput::class,
            provider: ListActionAccessesProvider::class,
            openapi: new Model\Operation(
                summary: 'List action accesses',
                responses: [
                    400 => new Model\Response('Invalid filter, sort or pagination parameter'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to list action accesses'),
                ],
                parameters: [
                    new Model\Parameter(
                        name: 'search',
                        in: 'query',
                        description: 'Plain text: keeps the action accesses whose name or description contains it',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                    new Model\Parameter(
                        name: 'activated',
                        in: 'query',
                        description: 'Keeps the enabled action accesses, or the disabled ones',
                        required: false,
                        schema: ['type' => 'boolean'],
                    ),
                    new Model\Parameter(
                        name: 'sort',
                        in: 'query',
                        description: 'Sort by one or several fields, in order of precedence (e.g. `sort[name]=asc`). '
                            . 'Default: name ascending.',
                        required: false,
                        style: 'deepObject',
                        explode: true,
                        schema: [
                            'type' => 'object',
                            'properties' => [
                                'name' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                                'description' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                                'activated' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                            ],
                        ],
                    ),
                ],
            ),
            security: self::CAN_READ,
            securityMessage: 'You are not allowed to list action accesses',
        ),
        // What the form offers: no stability guarantee.
        new GetCollection(
            uriTemplate: '/administration/action_accesses/access_groups',
            openapi: false,
            security: self::CAN_WRITE,
            securityMessage: 'You are not allowed to access access groups',
            itemUriTemplate: '/administration/action_accesses/{id}',
            output: LinkedAccessGroupOutput::class,
            provider: ListLinkedAccessGroupChoicesProvider::class,
        ),
        // only names the actions of the list below: always answers 404
        new NotExposed(uriTemplate: '/administration/action_accesses/actions/{id}'),
        new GetCollection(
            uriTemplate: '/administration/action_accesses/actions',
            paginationEnabled: false,
            itemUriTemplate: '/administration/action_accesses/actions/{id}',
            output: AccessActionOutput::class,
            provider: ListAccessActionsProvider::class,
            openapi: new Model\Operation(
                summary: 'List the actions an action access can allow',
                description: 'Those that can be done from this platform.',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to list actions'),
                ],
            ),
            security: self::CAN_READ,
            securityMessage: 'You are not allowed to list actions',
        ),
        new Get(
            uriTemplate: '/administration/action_accesses/{id}',
            requirements: ['id' => '[1-9]\d*'],
            provider: GetActionAccessProvider::class,
            openapi: new Model\Operation(
                summary: 'Get an action access',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to view action accesses'),
                    404 => new Model\Response('Action access not found'),
                ],
            ),
            security: self::CAN_READ,
            securityMessage: 'You are not allowed to view action accesses',
        ),
        new Post(
            uriTemplate: '/administration/action_accesses',
            input: CreateActionAccessInput::class,
            processor: CreateActionAccessProcessor::class,
            openapi: new Model\Operation(
                summary: 'Create an action access',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to create action accesses'),
                    409 => new Model\Response('An action access already has this name'),
                    422 => new Model\Response('Invalid input, an access group that does not exist, or an action this platform does not have'),
                ],
            ),
            security: self::CAN_WRITE,
            securityMessage: 'You are not allowed to create action accesses',
        ),
        new Patch(
            uriTemplate: '/administration/action_accesses/{id}',
            requirements: ['id' => '[1-9]\d*'],
            // Write-only action: no item provider, the handler loads the action access itself and answers 404 when missing.
            read: false,
            input: PatchActionAccessInput::class,
            processor: PatchActionAccessProcessor::class,
            openapi: new Model\Operation(
                summary: 'Update an action access',
                description: 'Partially updates an action access: a key left out is left untouched, a list sent replaces the '
                    . 'current one. Returns the updated action access.',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to update action accesses'),
                    404 => new Model\Response('Action access not found'),
                    409 => new Model\Response('An action access already has this name'),
                    422 => new Model\Response('Invalid input, an access group that does not exist, or an action this platform does not have'),
                ],
            ),
            security: self::CAN_WRITE,
            securityMessage: 'You are not allowed to update action accesses',
        ),
        new Delete(
            uriTemplate: '/administration/action_accesses/{id}',
            requirements: ['id' => '[1-9]\d*'],
            read: false,
            processor: DeleteActionAccessProcessor::class,
            openapi: new Model\Operation(
                summary: 'Delete an action access',
                description: 'The members of the linked access groups can no longer do the actions it allowed.',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to delete action accesses'),
                    404 => new Model\Response('Action access not found'),
                ],
            ),
            security: self::CAN_WRITE,
            securityMessage: 'You are not allowed to delete action accesses',
        ),
    ],
)]
final class ActionAccessResource
{
    private const CAN_WRITE = 'is_granted("' . ActionAccessPermissionEnum::CanReadAndWrite->value . '")';
    private const CAN_READ = 'is_granted("' . ActionAccessPermissionEnum::CanRead->value . '") or ' . self::CAN_WRITE;

    /**
     * @param list<LinkedAccessGroupOutput> $accessGroups
     * @param list<AccessActionEnum> $actions
     */
    public function __construct(
        #[ApiProperty(identifier: true, writable: false)]
        public int $id,
        public string $name,
        public string $description,
        public bool $activated,
        public array $accessGroups,
        public array $actions,
    ) {
    }
}
