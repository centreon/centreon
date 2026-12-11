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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\ServiceGroup;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\MonitoringConfiguration\Domain\Security\ServiceGroupPermissionEnum;
use App\MonitoringConfiguration\Domain\Security\ServicePermissionEnum;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\ServiceGroup\CreateServiceGroupProcessor;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\ServiceGroup\DeleteServiceGroupProcessor;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\ServiceGroup\DuplicateServiceGroupProcessor;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\ServiceGroup\GetServiceGroupProvider;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\ServiceGroup\ListServiceGroupsChoicesProvider;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\ServiceGroup\ListServiceGroupsProvider;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\ServiceGroup\PatchServiceGroupProcessor;

#[ApiResource(
    shortName: 'ServiceGroup',
    operations: [
        new GetCollection(
            uriTemplate: '/configuration/services/service_groups',
            openapi: false,
            security: 'is_granted("' . ServicePermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to access service groups',
            itemUriTemplate: '/configuration/service_groups/{id}',
            output: ServiceGroupChoicesOutput::class,
            provider: ListServiceGroupsChoicesProvider::class,
        ),
        new GetCollection(
            uriTemplate: '/configuration/service_groups',
            provider: ListServiceGroupsProvider::class,
            itemUriTemplate: '/configuration/service_groups/{id}',
            output: ServiceGroupCollectionOutput::class,
            openapi: new Model\Operation(
                summary: 'List service groups',
                responses: [
                    400 => new Model\Response('Invalid filter, sort or pagination parameter'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to list service groups'),
                ],
                parameters: [
                    new Model\Parameter(
                        name: 'search',
                        in: 'query',
                        description: 'Plain text: keeps the service groups whose name or alias contains it',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                    new Model\Parameter(
                        name: 'name[lk]',
                        in: 'query',
                        description: 'Keeps the service groups whose name contains the value',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                    new Model\Parameter(
                        name: 'alias[lk]',
                        in: 'query',
                        description: 'Keeps the service groups whose alias contains the value',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                    new Model\Parameter(
                        name: 'activated',
                        in: 'query',
                        description: 'Keeps the enabled (true) or the disabled (false) service groups',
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
                is_granted("' . ServiceGroupPermissionEnum::CanRead->value . '") or
                is_granted("' . ServiceGroupPermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to list service groups',
        ),
        new Get(
            uriTemplate: '/configuration/service_groups/{id}',
            requirements: ['id' => '[1-9]\d*'],
            provider: GetServiceGroupProvider::class,
            openapi: new Model\Operation(
                summary: 'Get a service group',
                description: 'Services and resource access rules list only what the user can see. `resource_access_rules` is returned on Cloud only.',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to view service groups'),
                    404 => new Model\Response('Service group not found'),
                ],
            ),
            security: '
                is_granted("' . ServiceGroupPermissionEnum::CanRead->value . '") or
                is_granted("' . ServiceGroupPermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to view service groups',
        ),
        new Post(
            uriTemplate: '/configuration/service_groups',
            itemUriTemplate: '/configuration/service_groups/{id}',
            input: CreateServiceGroupInput::class,
            processor: CreateServiceGroupProcessor::class,
            openapi: new Model\Operation(
                summary: 'Create a service group',
                description: 'Answers with the detail of the created group. On a Cloud platform, the group is given to '
                    . 'the resource access rules through their datasets.',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to create service groups'),
                    409 => new Model\Response('A service group took this name while the request was processed'),
                    422 => new Model\Response('Invalid value, a name already used, or a reference that does not exist or cannot be used'),
                ],
            ),
            security: 'is_granted("' . ServiceGroupPermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to create service groups',
        ),
        new Patch(
            uriTemplate: '/configuration/service_groups/{id}',
            requirements: ['id' => '[1-9]\d*'],
            status: 204,
            read: false,
            input: PatchServiceGroupInput::class,
            output: false,
            processor: PatchServiceGroupProcessor::class,
            openapi: new Model\Operation(
                summary: 'Update, enable or disable a service group',
                description: 'A key left out leaves its value untouched; `geo_coords` and `comment` sent as null are '
                    . 'unset. `{"activated": true}` or `{"activated": false}` alone enables or disables the group. A '
                    . 'relation change only touches what the user can see of the group.',
                responses: [
                    204 => new Model\Response('Service group updated'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to update service groups'),
                    404 => new Model\Response('Service group not found'),
                    409 => new Model\Response('Another service group took this name while the request was processed'),
                    415 => new Model\Response('The body is not sent as application/merge-patch+json'),
                    422 => new Model\Response('Invalid value, a name already used, two keys of one relation, or a reference that does not exist or cannot be used'),
                ],
            ),
            security: 'is_granted("' . ServiceGroupPermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to update service groups',
        ),
        new Delete(
            uriTemplate: '/configuration/service_groups/{id}',
            requirements: ['id' => '[1-9]\d*'],
            read: false,
            output: false,
            processor: DeleteServiceGroupProcessor::class,
            openapi: new Model\Operation(
                summary: 'Delete a service group',
                description: 'Also deletes every service dependency left without a parent service group.',
                responses: [
                    204 => new Model\Response('Service group deleted'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to delete service groups'),
                    404 => new Model\Response('Service group not found'),
                ],
            ),
            security: 'is_granted("' . ServiceGroupPermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to delete service groups',
        ),
        new Post(
            uriTemplate: '/configuration/service_groups/{id}/_duplicate',
            requirements: ['id' => '[1-9]\d*'],
            read: false,
            deserialize: false,
            validate: false,
            input: false,
            output: false,
            status: 204,
            processor: DuplicateServiceGroupProcessor::class,
            openapi: new Model\Operation(
                summary: 'Duplicate a service group',
                description: 'Makes one copy, named after the source with the first free "_<n>" suffix, with its '
                    . 'values, services, template pairs and ACL resources; on a Cloud platform, the rules of the '
                    . 'source give access to the copy. The links of host group services are not copied.',
                responses: [
                    204 => new Model\Response('Service group duplicated'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to duplicate service groups'),
                    404 => new Model\Response('Service group not found'),
                    409 => new Model\Response('Every suffixed name is already used by a service group'),
                    422 => new Model\Response('The generated name would exceed the maximum length'),
                ],
            ),
            security: 'is_granted("' . ServiceGroupPermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to duplicate service groups',
        ),
    ],
)]
final class ServiceGroupResource
{
    /** @var list<ServiceGroupServiceOutput> */
    public array $services = [];

    /** @var list<ServiceGroupServiceTemplateOutput> */
    public array $serviceTemplates = [];

    /** @var ?list<ServiceGroupResourceAccessRuleOutput> Cloud only */
    public ?array $resourceAccessRules = null;

    public function __construct(
        #[ApiProperty(identifier: true, writable: false)]
        public int $id,

        public string $name,

        public ?string $alias = null,

        public ?string $geoCoords = null,

        public ?string $comment = null,

        public bool $activated = true,
    ) {
    }
}
