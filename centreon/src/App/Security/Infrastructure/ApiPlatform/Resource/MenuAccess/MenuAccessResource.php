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

namespace App\Security\Infrastructure\ApiPlatform\Resource\MenuAccess;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\Security\Domain\Security\MenuAccessPermissionEnum;
use App\Security\Infrastructure\ApiPlatform\Resource\LinkedAccessGroup\LinkedAccessGroupOutput;
use App\Security\Infrastructure\ApiPlatform\State\LinkedAccessGroup\ListLinkedAccessGroupChoicesProvider;
use App\Security\Infrastructure\ApiPlatform\State\MenuAccess\CreateMenuAccessProcessor;
use App\Security\Infrastructure\ApiPlatform\State\MenuAccess\DeleteMenuAccessProcessor;
use App\Security\Infrastructure\ApiPlatform\State\MenuAccess\GetMenuAccessProvider;
use App\Security\Infrastructure\ApiPlatform\State\MenuAccess\ListMenuAccessesProvider;
use App\Security\Infrastructure\ApiPlatform\State\MenuAccess\ListMenuPagesProvider;
use App\Security\Infrastructure\ApiPlatform\State\MenuAccess\PatchMenuAccessProcessor;

/**
 * An entry of Administration > ACL > Menus Access. Reading takes at least the read-only right on this page, writing
 * takes the read-write one.
 */
#[ApiResource(
    shortName: 'MenuAccess',
    operations: [
        new GetCollection(
            uriTemplate: '/administration/menu_accesses',
            itemUriTemplate: '/administration/menu_accesses/{id}',
            output: MenuAccessListItemOutput::class,
            provider: ListMenuAccessesProvider::class,
            openapi: new Model\Operation(
                summary: 'List menu accesses',
                responses: [
                    400 => new Model\Response('Invalid filter, sort or pagination parameter'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to list menu accesses'),
                ],
                parameters: [
                    new Model\Parameter(
                        name: 'search',
                        in: 'query',
                        description: 'Plain text: keeps the menu accesses whose name or alias contains it',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                    new Model\Parameter(
                        name: 'activated',
                        in: 'query',
                        description: 'Keeps the enabled menu accesses, or the disabled ones',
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
            securityMessage: 'You are not allowed to list menu accesses',
        ),
        // What the form offers: no stability guarantee.
        new GetCollection(
            uriTemplate: '/administration/menu_accesses/access_groups',
            openapi: false,
            security: self::CAN_WRITE,
            securityMessage: 'You are not allowed to access access groups',
            itemUriTemplate: '/administration/menu_accesses/{id}',
            output: LinkedAccessGroupOutput::class,
            provider: ListLinkedAccessGroupChoicesProvider::class,
        ),
        new GetCollection(
            uriTemplate: '/administration/menu_accesses/pages',
            paginationEnabled: false,
            itemUriTemplate: '/administration/menu_accesses/{id}',
            output: MenuPageOutput::class,
            provider: ListMenuPagesProvider::class,
            openapi: new Model\Operation(
                summary: 'List the pages a menu access can open',
                description: 'The whole menu, a parent always before its children.',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to list pages'),
                ],
            ),
            security: self::CAN_READ,
            securityMessage: 'You are not allowed to list pages',
        ),
        new Get(
            uriTemplate: '/administration/menu_accesses/{id}',
            requirements: ['id' => '[1-9]\d*'],
            provider: GetMenuAccessProvider::class,
            openapi: new Model\Operation(
                summary: 'Get a menu access',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to view menu accesses'),
                    404 => new Model\Response('Menu access not found'),
                ],
            ),
            security: self::CAN_READ,
            securityMessage: 'You are not allowed to view menu accesses',
        ),
        new Post(
            uriTemplate: '/administration/menu_accesses',
            input: CreateMenuAccessInput::class,
            processor: CreateMenuAccessProcessor::class,
            openapi: new Model\Operation(
                summary: 'Create a menu access',
                description: 'The parents of a page are not added: send them too, or the page stays out of reach.',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to create menu accesses'),
                    409 => new Model\Response('A menu access already has this name'),
                    422 => new Model\Response('Invalid input, or an access group or a page that does not exist'),
                ],
            ),
            security: self::CAN_WRITE,
            securityMessage: 'You are not allowed to create menu accesses',
        ),
        new Patch(
            uriTemplate: '/administration/menu_accesses/{id}',
            requirements: ['id' => '[1-9]\d*'],
            // Write-only action: no item provider, the handler loads the menu access itself and answers 404 when missing.
            read: false,
            input: PatchMenuAccessInput::class,
            processor: PatchMenuAccessProcessor::class,
            openapi: new Model\Operation(
                summary: 'Update a menu access',
                description: 'Partially updates a menu access: a key left out is left untouched, a list sent replaces the '
                    . 'current one. The parents of a page are not added: send them too, or the page stays out of reach. '
                    . 'Returns the updated menu access.',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to update menu accesses'),
                    404 => new Model\Response('Menu access not found'),
                    409 => new Model\Response('A menu access already has this name'),
                    422 => new Model\Response('Invalid input, or an access group or a page that does not exist'),
                ],
            ),
            security: self::CAN_WRITE,
            securityMessage: 'You are not allowed to update menu accesses',
        ),
        new Delete(
            uriTemplate: '/administration/menu_accesses/{id}',
            requirements: ['id' => '[1-9]\d*'],
            read: false,
            processor: DeleteMenuAccessProcessor::class,
            openapi: new Model\Operation(
                summary: 'Delete a menu access',
                description: 'The members of the linked access groups lose the pages it gave.',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to delete menu accesses'),
                    404 => new Model\Response('Menu access not found'),
                ],
            ),
            security: self::CAN_WRITE,
            securityMessage: 'You are not allowed to delete menu accesses',
        ),
    ],
)]
final class MenuAccessResource
{
    private const CAN_WRITE = 'is_granted("' . MenuAccessPermissionEnum::CanReadAndWrite->value . '")';
    private const CAN_READ = 'is_granted("' . MenuAccessPermissionEnum::CanRead->value . '") or ' . self::CAN_WRITE;

    /**
     * @param list<LinkedAccessGroupOutput> $accessGroups
     * @param list<MenuPageRightOutput> $pages
     */
    public function __construct(
        #[ApiProperty(identifier: true, writable: false)]
        public int $id,
        public string $name,
        public string $alias,
        public string $comment,
        public bool $activated,
        public array $accessGroups,
        #[ApiProperty(description: 'The pages it opens, those the platform does not show included; any other is not accessible')]
        public array $pages,
    ) {
    }
}
