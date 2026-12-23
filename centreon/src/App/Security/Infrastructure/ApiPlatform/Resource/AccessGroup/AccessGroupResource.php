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

namespace App\Security\Infrastructure\ApiPlatform\Resource\AccessGroup;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\Security\Domain\Aggregate\AccessGroupLinkTypeEnum;
use App\Security\Domain\Security\AccessGroupPermissionEnum;
use App\Security\Infrastructure\ApiPlatform\State\AccessGroup\CreateAccessGroupProcessor;
use App\Security\Infrastructure\ApiPlatform\State\AccessGroup\DeleteAccessGroupProcessor;
use App\Security\Infrastructure\ApiPlatform\State\AccessGroup\GetAccessGroupProvider;
use App\Security\Infrastructure\ApiPlatform\State\AccessGroup\ListAccessGroupLinkChoicesProvider;
use App\Security\Infrastructure\ApiPlatform\State\AccessGroup\ListAccessGroupsProvider;
use App\Security\Infrastructure\ApiPlatform\State\AccessGroup\PatchAccessGroupProcessor;

/**
 * A group of Administration > ACL > Access Groups. Readable with the menu access, read-only or read-write; writable
 * with the read-write access. The rules of Resource Access Management are not access groups here.
 */
#[ApiResource(
    shortName: 'AccessGroup',
    operations: [
        new GetCollection(
            uriTemplate: '/administration/access_groups',
            itemUriTemplate: '/administration/access_groups/{id}',
            output: AccessGroupListItemOutput::class,
            provider: ListAccessGroupsProvider::class,
            openapi: new Model\Operation(
                summary: 'List access groups',
                responses: [
                    400 => new Model\Response('Invalid filter, sort or pagination parameter'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to list access groups'),
                ],
                parameters: [
                    new Model\Parameter(
                        name: 'search',
                        in: 'query',
                        description: 'Plain text: keeps the groups whose name or alias contains it',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                    new Model\Parameter(
                        name: 'activated',
                        in: 'query',
                        description: 'Keeps the enabled groups, or the disabled ones',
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
                                'alias' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                                'activated' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                            ],
                        ],
                    ),
                ],
            ),
            security: self::CAN_READ,
            securityMessage: 'You are not allowed to list access groups',
        ),
        // The selectors of the form, for those who can save it: no stability guarantee.
        new GetCollection(
            uriTemplate: '/administration/access_groups/contacts',
            openapi: false,
            security: self::CAN_WRITE,
            securityMessage: 'You are not allowed to access contacts',
            itemUriTemplate: '/administration/access_groups/{id}',
            output: AccessGroupLinkOutput::class,
            provider: ListAccessGroupLinkChoicesProvider::class,
            extraProperties: [ListAccessGroupLinkChoicesProvider::LINK_TYPE => AccessGroupLinkTypeEnum::Contact->value],
        ),
        new GetCollection(
            uriTemplate: '/administration/access_groups/contact_groups',
            openapi: false,
            security: self::CAN_WRITE,
            securityMessage: 'You are not allowed to access contact groups',
            itemUriTemplate: '/administration/access_groups/{id}',
            output: AccessGroupLinkOutput::class,
            provider: ListAccessGroupLinkChoicesProvider::class,
            extraProperties: [ListAccessGroupLinkChoicesProvider::LINK_TYPE => AccessGroupLinkTypeEnum::ContactGroup->value],
        ),
        new GetCollection(
            uriTemplate: '/administration/access_groups/menu_accesses',
            openapi: false,
            security: self::CAN_WRITE,
            securityMessage: 'You are not allowed to access menu accesses',
            itemUriTemplate: '/administration/access_groups/{id}',
            output: AccessGroupLinkOutput::class,
            provider: ListAccessGroupLinkChoicesProvider::class,
            extraProperties: [ListAccessGroupLinkChoicesProvider::LINK_TYPE => AccessGroupLinkTypeEnum::MenuAccess->value],
        ),
        new GetCollection(
            uriTemplate: '/administration/access_groups/action_accesses',
            openapi: false,
            security: self::CAN_WRITE,
            securityMessage: 'You are not allowed to access action accesses',
            itemUriTemplate: '/administration/access_groups/{id}',
            output: AccessGroupLinkOutput::class,
            provider: ListAccessGroupLinkChoicesProvider::class,
            extraProperties: [ListAccessGroupLinkChoicesProvider::LINK_TYPE => AccessGroupLinkTypeEnum::ActionAccess->value],
        ),
        new GetCollection(
            uriTemplate: '/administration/access_groups/resource_accesses',
            openapi: false,
            security: self::CAN_WRITE,
            securityMessage: 'You are not allowed to access resource accesses',
            itemUriTemplate: '/administration/access_groups/{id}',
            output: AccessGroupLinkOutput::class,
            provider: ListAccessGroupLinkChoicesProvider::class,
            extraProperties: [ListAccessGroupLinkChoicesProvider::LINK_TYPE => AccessGroupLinkTypeEnum::ResourceAccess->value],
        ),
        new Get(
            uriTemplate: '/administration/access_groups/{id}',
            requirements: ['id' => '[1-9]\d*'],
            provider: GetAccessGroupProvider::class,
            openapi: new Model\Operation(
                summary: 'Get an access group',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to view access groups'),
                    404 => new Model\Response('Access group not found'),
                ],
            ),
            security: self::CAN_READ,
            securityMessage: 'You are not allowed to view access groups',
        ),
        new Post(
            uriTemplate: '/administration/access_groups',
            input: CreateAccessGroupInput::class,
            processor: CreateAccessGroupProcessor::class,
            openapi: new Model\Operation(
                summary: 'Create an access group',
                description: 'The resources the group gives access to are computed within a minute.',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to create access groups'),
                    409 => new Model\Response('An access group already has this name'),
                    422 => new Model\Response('Invalid input, or a linked entity that does not exist'),
                ],
            ),
            security: self::CAN_WRITE,
            securityMessage: 'You are not allowed to create access groups',
        ),
        new Patch(
            uriTemplate: '/administration/access_groups/{id}',
            requirements: ['id' => '[1-9]\d*'],
            // Write-only action: no item provider, the handler loads the group itself and answers 404 when missing.
            read: false,
            input: PatchAccessGroupInput::class,
            processor: PatchAccessGroupProcessor::class,
            openapi: new Model\Operation(
                summary: 'Update an access group',
                description: 'Partially updates a group: a key left out is left untouched, a list sent replaces the '
                    . 'current one. Returns the updated group.',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to update access groups'),
                    404 => new Model\Response('Access group not found'),
                    409 => new Model\Response('An access group already has this name'),
                    422 => new Model\Response('Invalid input, or a linked entity that does not exist'),
                ],
            ),
            security: self::CAN_WRITE,
            securityMessage: 'You are not allowed to update access groups',
        ),
        new Delete(
            uriTemplate: '/administration/access_groups/{id}',
            requirements: ['id' => '[1-9]\d*'],
            read: false,
            processor: DeleteAccessGroupProcessor::class,
            openapi: new Model\Operation(
                summary: 'Delete an access group',
                description: 'Its members lose the accesses it gave, and the rules of the identity providers that '
                    . 'gave the group are deleted.',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to delete access groups'),
                    404 => new Model\Response('Access group not found'),
                ],
            ),
            security: self::CAN_WRITE,
            securityMessage: 'You are not allowed to delete access groups',
        ),
    ],
)]
final class AccessGroupResource
{
    private const CAN_WRITE = 'is_granted("' . AccessGroupPermissionEnum::CanReadAndWrite->value . '")';
    private const CAN_READ = 'is_granted("' . AccessGroupPermissionEnum::CanRead->value . '") or ' . self::CAN_WRITE;

    /**
     * @param list<AccessGroupContactOutput> $contacts
     * @param list<AccessGroupLinkOutput> $contactGroups
     * @param list<AccessGroupLinkOutput> $menuAccesses
     * @param list<AccessGroupLinkOutput> $actionAccesses
     * @param list<AccessGroupLinkOutput> $resourceAccesses
     */
    public function __construct(
        #[ApiProperty(identifier: true, writable: false)]
        public int $id,
        public string $name,
        public string $alias,
        public bool $activated,
        public array $contacts,
        public array $contactGroups,
        public array $menuAccesses,
        public array $actionAccesses,
        public array $resourceAccesses,
        #[ApiProperty(description: 'How many rules of the identity providers give the group to the users who log in: they are deleted with it', writable: false)]
        public int $identityProviderRulesCount,
    ) {
    }
}
