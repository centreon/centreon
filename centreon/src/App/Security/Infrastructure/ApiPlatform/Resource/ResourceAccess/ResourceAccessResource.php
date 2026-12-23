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

namespace App\Security\Infrastructure\ApiPlatform\Resource\ResourceAccess;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\Security\Domain\Aggregate\ResourceAccessTargetTypeEnum;
use App\Security\Domain\Security\ResourceAccessPermissionEnum;
use App\Security\Infrastructure\ApiPlatform\Resource\LinkedAccessGroup\LinkedAccessGroupOutput;
use App\Security\Infrastructure\ApiPlatform\State\LinkedAccessGroup\ListLinkedAccessGroupChoicesProvider;
use App\Security\Infrastructure\ApiPlatform\State\ResourceAccess\CreateResourceAccessProcessor;
use App\Security\Infrastructure\ApiPlatform\State\ResourceAccess\DeleteResourceAccessProcessor;
use App\Security\Infrastructure\ApiPlatform\State\ResourceAccess\GetResourceAccessProvider;
use App\Security\Infrastructure\ApiPlatform\State\ResourceAccess\ListResourceAccessesProvider;
use App\Security\Infrastructure\ApiPlatform\State\ResourceAccess\ListResourceAccessTargetChoicesProvider;
use App\Security\Infrastructure\ApiPlatform\State\ResourceAccess\PatchResourceAccessProcessor;

/**
 * An entry of Administration > ACL > Resources Access. Reading takes at least the read-only right on this page, writing
 * takes the read-write one.
 */
#[ApiResource(
    shortName: 'ResourceAccess',
    operations: [
        new GetCollection(
            uriTemplate: '/administration/resource_accesses',
            itemUriTemplate: '/administration/resource_accesses/{id}',
            output: ResourceAccessListItemOutput::class,
            provider: ListResourceAccessesProvider::class,
            openapi: new Model\Operation(
                summary: 'List resource accesses',
                responses: [
                    400 => new Model\Response('Invalid filter, sort or pagination parameter'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to list resource accesses'),
                ],
                parameters: [
                    new Model\Parameter(
                        name: 'search',
                        in: 'query',
                        description: 'Plain text: keeps the resource accesses whose name or description contains it',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                    new Model\Parameter(
                        name: 'activated',
                        in: 'query',
                        description: 'Keeps the enabled resource accesses, or the disabled ones',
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
            securityMessage: 'You are not allowed to list resource accesses',
        ),
        // What the form offers: no stability guarantee.
        new GetCollection(
            uriTemplate: '/administration/resource_accesses/access_groups',
            openapi: false,
            security: self::CAN_WRITE,
            securityMessage: 'You are not allowed to access access groups',
            itemUriTemplate: '/administration/resource_accesses/{id}',
            output: LinkedAccessGroupOutput::class,
            provider: ListLinkedAccessGroupChoicesProvider::class,
        ),
        new GetCollection(
            uriTemplate: '/administration/resource_accesses/hosts',
            openapi: false,
            security: self::CAN_WRITE,
            securityMessage: 'You are not allowed to access hosts',
            itemUriTemplate: '/administration/resource_accesses/{id}',
            output: ResourceAccessTargetOutput::class,
            provider: ListResourceAccessTargetChoicesProvider::class,
            extraProperties: [ListResourceAccessTargetChoicesProvider::TARGET_TYPE => ResourceAccessTargetTypeEnum::Host->value],
        ),
        new GetCollection(
            uriTemplate: '/administration/resource_accesses/host_groups',
            openapi: false,
            security: self::CAN_WRITE,
            securityMessage: 'You are not allowed to access host groups',
            itemUriTemplate: '/administration/resource_accesses/{id}',
            output: ResourceAccessTargetOutput::class,
            provider: ListResourceAccessTargetChoicesProvider::class,
            extraProperties: [ListResourceAccessTargetChoicesProvider::TARGET_TYPE => ResourceAccessTargetTypeEnum::HostGroup->value],
        ),
        new GetCollection(
            uriTemplate: '/administration/resource_accesses/service_groups',
            openapi: false,
            security: self::CAN_WRITE,
            securityMessage: 'You are not allowed to access service groups',
            itemUriTemplate: '/administration/resource_accesses/{id}',
            output: ResourceAccessTargetOutput::class,
            provider: ListResourceAccessTargetChoicesProvider::class,
            extraProperties: [ListResourceAccessTargetChoicesProvider::TARGET_TYPE => ResourceAccessTargetTypeEnum::ServiceGroup->value],
        ),
        new GetCollection(
            uriTemplate: '/administration/resource_accesses/meta_services',
            openapi: false,
            security: self::CAN_WRITE,
            securityMessage: 'You are not allowed to access meta services',
            itemUriTemplate: '/administration/resource_accesses/{id}',
            output: ResourceAccessTargetOutput::class,
            provider: ListResourceAccessTargetChoicesProvider::class,
            extraProperties: [ListResourceAccessTargetChoicesProvider::TARGET_TYPE => ResourceAccessTargetTypeEnum::MetaService->value],
        ),
        new GetCollection(
            uriTemplate: '/administration/resource_accesses/image_folders',
            openapi: false,
            security: self::CAN_WRITE,
            securityMessage: 'You are not allowed to access image folders',
            itemUriTemplate: '/administration/resource_accesses/{id}',
            output: ResourceAccessTargetOutput::class,
            provider: ListResourceAccessTargetChoicesProvider::class,
            extraProperties: [ListResourceAccessTargetChoicesProvider::TARGET_TYPE => ResourceAccessTargetTypeEnum::ImageFolder->value],
        ),
        new GetCollection(
            uriTemplate: '/administration/resource_accesses/pollers',
            openapi: false,
            security: self::CAN_WRITE,
            securityMessage: 'You are not allowed to access pollers',
            itemUriTemplate: '/administration/resource_accesses/{id}',
            output: ResourceAccessTargetOutput::class,
            provider: ListResourceAccessTargetChoicesProvider::class,
            extraProperties: [ListResourceAccessTargetChoicesProvider::TARGET_TYPE => ResourceAccessTargetTypeEnum::Poller->value],
        ),
        new GetCollection(
            uriTemplate: '/administration/resource_accesses/host_categories',
            openapi: false,
            security: self::CAN_WRITE,
            securityMessage: 'You are not allowed to access host categories',
            itemUriTemplate: '/administration/resource_accesses/{id}',
            output: ResourceAccessTargetOutput::class,
            provider: ListResourceAccessTargetChoicesProvider::class,
            extraProperties: [ListResourceAccessTargetChoicesProvider::TARGET_TYPE => ResourceAccessTargetTypeEnum::HostCategory->value],
        ),
        new GetCollection(
            uriTemplate: '/administration/resource_accesses/service_categories',
            openapi: false,
            security: self::CAN_WRITE,
            securityMessage: 'You are not allowed to access service categories',
            itemUriTemplate: '/administration/resource_accesses/{id}',
            output: ResourceAccessTargetOutput::class,
            provider: ListResourceAccessTargetChoicesProvider::class,
            extraProperties: [ListResourceAccessTargetChoicesProvider::TARGET_TYPE => ResourceAccessTargetTypeEnum::ServiceCategory->value],
        ),
        new Get(
            uriTemplate: '/administration/resource_accesses/{id}',
            requirements: ['id' => '[1-9]\d*'],
            provider: GetResourceAccessProvider::class,
            openapi: new Model\Operation(
                summary: 'Get a resource access',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to view resource accesses'),
                    404 => new Model\Response('Resource access not found'),
                ],
            ),
            security: self::CAN_READ,
            securityMessage: 'You are not allowed to view resource accesses',
        ),
        new Post(
            uriTemplate: '/administration/resource_accesses',
            input: CreateResourceAccessInput::class,
            processor: CreateResourceAccessProcessor::class,
            openapi: new Model\Operation(
                summary: 'Create a resource access',
                description: 'The ids of a type whose `all_…` flag is on are ignored.',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to create resource accesses'),
                    409 => new Model\Response('A resource access already has this name'),
                    422 => new Model\Response('Invalid input, or an access group or a target that does not exist'),
                ],
            ),
            security: self::CAN_WRITE,
            securityMessage: 'You are not allowed to create resource accesses',
        ),
        new Patch(
            uriTemplate: '/administration/resource_accesses/{id}',
            requirements: ['id' => '[1-9]\d*'],
            // Write-only action: no item provider, the handler loads the resource access itself and answers 404 when missing.
            read: false,
            input: PatchResourceAccessInput::class,
            processor: PatchResourceAccessProcessor::class,
            openapi: new Model\Operation(
                summary: 'Update a resource access',
                description: 'Partially updates a resource access: a key left out is left untouched, a list sent replaces the '
                    . 'current one. The ids of a type whose `all_…` flag is on are ignored: send this flag as false with '
                    . 'them. Returns the updated resource access.',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to update resource accesses'),
                    404 => new Model\Response('Resource access not found'),
                    409 => new Model\Response('A resource access already has this name'),
                    422 => new Model\Response('Invalid input, or an access group or a target that does not exist'),
                ],
            ),
            security: self::CAN_WRITE,
            securityMessage: 'You are not allowed to update resource accesses',
        ),
        new Delete(
            uriTemplate: '/administration/resource_accesses/{id}',
            requirements: ['id' => '[1-9]\d*'],
            read: false,
            processor: DeleteResourceAccessProcessor::class,
            openapi: new Model\Operation(
                summary: 'Delete a resource access',
                description: 'The members of the linked access groups no longer see the resources it opened.',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to delete resource accesses'),
                    404 => new Model\Response('Resource access not found'),
                ],
            ),
            security: self::CAN_WRITE,
            securityMessage: 'You are not allowed to delete resource accesses',
        ),
    ],
)]
final class ResourceAccessResource
{
    private const CAN_WRITE = 'is_granted("' . ResourceAccessPermissionEnum::CanReadAndWrite->value . '")';
    private const CAN_READ = 'is_granted("' . ResourceAccessPermissionEnum::CanRead->value . '") or ' . self::CAN_WRITE;

    /**
     * @param list<LinkedAccessGroupOutput> $accessGroups
     * @param list<ResourceAccessTargetOutput> $hosts
     * @param list<ResourceAccessTargetOutput> $hostGroups
     * @param list<ResourceAccessTargetOutput> $excludedHosts
     * @param list<ResourceAccessTargetOutput> $serviceGroups
     * @param list<ResourceAccessTargetOutput> $metaServices
     * @param list<ResourceAccessTargetOutput> $imageFolders
     * @param list<ResourceAccessTargetOutput> $pollers
     * @param list<ResourceAccessTargetOutput> $hostCategories
     * @param list<ResourceAccessTargetOutput> $serviceCategories
     */
    public function __construct(
        #[ApiProperty(identifier: true, writable: false)]
        public int $id,
        public string $name,
        public string $description,
        public string $comment,
        public bool $activated,
        public array $accessGroups,
        #[ApiProperty(description: 'Those created later included: `hosts` is then empty')]
        public bool $allHosts,
        public array $hosts,
        #[ApiProperty(description: 'Those created later included: `host_groups` is then empty')]
        public bool $allHostGroups,
        public array $hostGroups,
        public array $excludedHosts,
        #[ApiProperty(description: 'Those created later included: `service_groups` is then empty')]
        public bool $allServiceGroups,
        public array $serviceGroups,
        public array $metaServices,
        #[ApiProperty(description: 'Those created later included: `image_folders` is then empty')]
        public bool $allImageFolders,
        public array $imageFolders,
        public array $pollers,
        public array $hostCategories,
        public array $serviceCategories,
    ) {
    }
}
