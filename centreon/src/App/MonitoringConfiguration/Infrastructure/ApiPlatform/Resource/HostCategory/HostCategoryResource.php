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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\HostCategory;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\MonitoringConfiguration\Domain\Security\HostCategoryPermissionEnum;
use App\MonitoringConfiguration\Domain\Security\HostPermissionEnum;
use App\MonitoringConfiguration\Domain\Security\HostTemplatePermissionEnum;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Host\HostTemplateOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Host\RelatedHostOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\HostCategory\CreateHostCategoryProcessor;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\HostCategory\GetHostCategoryProvider;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\HostCategory\ListHostCategoriesChoicesProvider;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\HostCategory\ListHostCategoriesProvider;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\HostCategory\PatchHostCategoryProcessor;

#[ApiResource(
    shortName: 'HostCategory',
    operations: [
        new GetCollection(
            uriTemplate: '/configuration/hosts/host_categories',
            openapi: false,
            security: 'is_granted("' . HostPermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to access host categories',
            itemUriTemplate: '/configuration/host_categories/{id}',
            output: HostCategoryChoicesOutput::class,
            provider: ListHostCategoriesChoicesProvider::class,
        ),
        new GetCollection(
            uriTemplate: '/configuration/host_templates/host_categories',
            openapi: false,
            security: 'is_granted("' . HostTemplatePermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to access host categories',
            itemUriTemplate: '/configuration/host_categories/{id}',
            output: HostCategoryChoicesOutput::class,
            provider: ListHostCategoriesChoicesProvider::class,
        ),
        new GetCollection(
            uriTemplate: '/configuration/host_categories',
            provider: ListHostCategoriesProvider::class,
            itemUriTemplate: '/configuration/host_categories/{id}',
            output: HostCategoryCollectionOutput::class,
            openapi: new Model\Operation(
                summary: 'List host categories',
                description: 'Host severities are listed apart. The host counts leave out host templates and the hosts the user cannot see.',
                responses: [
                    400 => new Model\Response('Invalid filter, sort or pagination parameter'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to list host categories'),
                ],
                parameters: [
                    new Model\Parameter(
                        name: 'search',
                        in: 'query',
                        description: 'Plain text: keeps the host categories whose name or alias contains it',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                    new Model\Parameter(
                        name: 'name[lk]',
                        in: 'query',
                        description: 'Keeps the host categories whose name contains the value',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                    new Model\Parameter(
                        name: 'alias[lk]',
                        in: 'query',
                        description: 'Keeps the host categories whose alias contains the value',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                    new Model\Parameter(
                        name: 'activated',
                        in: 'query',
                        description: 'Keeps the enabled (true) or the disabled (false) host categories',
                        required: false,
                        schema: ['type' => 'boolean'],
                    ),
                    new Model\Parameter(
                        name: 'sort[name]',
                        in: 'query',
                        description: 'Sort by name (default: name ascending)',
                        required: false,
                        schema: ['type' => 'string', 'enum' => ['asc', 'desc']],
                    ),
                    new Model\Parameter(
                        name: 'sort[activated]',
                        in: 'query',
                        description: 'Sort by status',
                        required: false,
                        schema: ['type' => 'string', 'enum' => ['asc', 'desc']],
                    ),
                ],
            ),
            security: '
                is_granted("' . HostCategoryPermissionEnum::CanRead->value . '") or
                is_granted("' . HostCategoryPermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to list host categories',
        ),
        new Get(
            uriTemplate: '/configuration/host_categories/{id}',
            requirements: ['id' => '[1-9]\d*'],
            provider: GetHostCategoryProvider::class,
            openapi: new Model\Operation(
                summary: 'Get a host category',
                description: '`hosts` and the host counts list only the hosts the user can see.',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to view host categories'),
                    404 => new Model\Response('Host category not found'),
                ],
            ),
            security: '
                is_granted("' . HostCategoryPermissionEnum::CanRead->value . '") or
                is_granted("' . HostCategoryPermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to view host categories',
        ),
        new Post(
            uriTemplate: '/configuration/host_categories',
            itemUriTemplate: '/configuration/host_categories/{id}',
            input: CreateHostCategoryInput::class,
            processor: CreateHostCategoryProcessor::class,
            openapi: new Model\Operation(
                summary: 'Create a host category',
                description: 'Answers with the detail of the created category.',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to create host categories'),
                    409 => new Model\Response('A host category or severity took this name while the request was processed'),
                    422 => new Model\Response('Invalid value, a name already used, or a host or host template that does not exist or cannot be used'),
                ],
            ),
            security: 'is_granted("' . HostCategoryPermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to create host categories',
        ),
        new Patch(
            uriTemplate: '/configuration/host_categories/{id}',
            requirements: ['id' => '[1-9]\d*'],
            status: 204,
            // Write-only: the handler loads the category itself and answers 404 when it is missing or out of scope.
            read: false,
            input: PatchHostCategoryInput::class,
            output: false,
            processor: PatchHostCategoryProcessor::class,
            openapi: new Model\Operation(
                summary: 'Update, enable or disable a host category',
                description: 'A key left out leaves its value untouched; `comment` sent as null is unset. '
                    . '`{"activated": true}` or `{"activated": false}` alone enables or disables the category. The hosts '
                    . 'and the host templates each have three keys, of which only one can be sent: the list is replaced, '
                    . 'added to ("_to_add") or removed from ("_to_remove"); the hosts the user cannot see stay linked.',
                responses: [
                    204 => new Model\Response('Host category updated (or left as it was when nothing changed)'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to update host categories'),
                    404 => new Model\Response('Host category not found'),
                    409 => new Model\Response('Another host category or severity already uses this name'),
                    415 => new Model\Response('The body is not sent as application/merge-patch+json'),
                    422 => new Model\Response('Invalid value, two keys of one relation, or a host or host template that does not exist or cannot be used'),
                ],
            ),
            security: 'is_granted("' . HostCategoryPermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to update host categories',
        ),
    ],
)]
final class HostCategoryResource
{
    public int $enabledHostsCount = 0;

    public int $disabledHostsCount = 0;

    /** @var list<RelatedHostOutput> */
    public array $hosts = [];

    /** @var list<HostTemplateOutput> */
    public array $hostTemplates = [];

    public function __construct(
        #[ApiProperty(identifier: true, writable: false)]
        public int $id,

        public string $name,

        public ?string $alias = null,

        public ?string $comment = null,

        public bool $activated = true,
    ) {
    }
}
