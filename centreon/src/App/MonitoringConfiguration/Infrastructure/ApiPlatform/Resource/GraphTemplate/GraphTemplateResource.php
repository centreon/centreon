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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphTemplate;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateBaseEnum;
use App\MonitoringConfiguration\Domain\Security\GraphTemplatePermissionEnum;
use App\MonitoringConfiguration\Domain\Security\ServicePermissionEnum;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphTemplate\CreateGraphTemplateProcessor;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphTemplate\DeleteGraphTemplateProcessor;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphTemplate\GetGraphTemplateProvider;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphTemplate\ListGraphTemplatesChoicesProvider;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphTemplate\ListGraphTemplatesProvider;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphTemplate\PatchGraphTemplateProcessor;
use App\Shared\Infrastructure\ApiPlatform\Routing\PlatformCondition;

/**
 * A template of Monitoring > Performances > Templates: how the graphs of a service scale and bound its values.
 * Readable with the menu access, read-only or read-write; writable with the read-write access.
 */
#[ApiResource(
    shortName: 'GraphTemplate',
    operations: [
        new GetCollection(
            uriTemplate: '/configuration/graph_templates',
            provider: ListGraphTemplatesProvider::class,
            openapi: new Model\Operation(
                summary: 'List graph templates',
                responses: [
                    400 => new Model\Response('Invalid filter, sort or pagination parameter'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to list graph templates'),
                ],
                parameters: [
                    new Model\Parameter(
                        name: 'search',
                        in: 'query',
                        description: 'Plain text: keeps the templates whose name contains it',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                    new Model\Parameter(
                        name: 'name[lk]',
                        in: 'query',
                        description: 'Keeps the templates whose name contains the value',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                    new Model\Parameter(
                        name: 'sort',
                        in: 'query',
                        description: 'Sort by one or several fields, in order of precedence (e.g. `sort[name]=asc`). '
                            . 'Default: name ascending. Asc on `is_default` lists the default template last.',
                        required: false,
                        style: 'deepObject',
                        explode: true,
                        schema: [
                            'type' => 'object',
                            'properties' => [
                                'name' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                                'base' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                                'is_default' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                            ],
                        ],
                    ),
                ],
            ),
            security: '
                is_granted("' . GraphTemplatePermissionEnum::CanRead->value . '") or
                is_granted("' . GraphTemplatePermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to list graph templates',
        ),
        // The service form's selector: no stability guarantee.
        new GetCollection(
            uriTemplate: '/configuration/services/graph_templates',
            condition: PlatformCondition::ON_PREMISE_ONLY,
            openapi: false,
            security: 'is_granted("' . ServicePermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to access graph templates',
            itemUriTemplate: '/configuration/graph_templates/{id}',
            output: GraphTemplateChoicesOutput::class,
            provider: ListGraphTemplatesChoicesProvider::class,
        ),
        new Get(
            uriTemplate: '/configuration/graph_templates/{id}',
            requirements: ['id' => '[1-9]\d*'],
            provider: GetGraphTemplateProvider::class,
            openapi: new Model\Operation(
                summary: 'Get a graph template',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to view graph templates'),
                    404 => new Model\Response('Graph template not found'),
                ],
            ),
            security: '
                is_granted("' . GraphTemplatePermissionEnum::CanRead->value . '") or
                is_granted("' . GraphTemplatePermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to view graph templates',
        ),
        new Post(
            uriTemplate: '/configuration/graph_templates',
            input: CreateGraphTemplateInput::class,
            processor: CreateGraphTemplateProcessor::class,
            openapi: new Model\Operation(
                summary: 'Create a graph template',
                description: 'Only the name is required. A template made the default replaces the current default, '
                    . 'in the same change.',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to create graph templates'),
                    409 => new Model\Response('A graph template already has this name'),
                    422 => new Model\Response('Invalid input'),
                ],
            ),
            security: 'is_granted("' . GraphTemplatePermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to create graph templates',
        ),
        new Patch(
            uriTemplate: '/configuration/graph_templates/{id}',
            requirements: ['id' => '[1-9]\d*'],
            // Write-only action: no item provider, the handler loads the template itself and answers 404 when missing.
            read: false,
            input: PatchGraphTemplateInput::class,
            processor: PatchGraphTemplateProcessor::class,
            openapi: new Model\Operation(
                summary: 'Update a graph template',
                description: 'Partially updates a template: a key left out is left untouched, a key sent as null '
                    . 'clears the value when it can be cleared. Making a template the default replaces the current '
                    . 'default, in the same change; the default template cannot be unset by itself. Returns the '
                    . 'updated template.',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to update graph templates'),
                    404 => new Model\Response('Graph template not found'),
                    409 => new Model\Response('A graph template already has this name'),
                    422 => new Model\Response('Invalid input, or the default template unset'),
                ],
            ),
            security: 'is_granted("' . GraphTemplatePermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to update graph templates',
        ),
        new Delete(
            uriTemplate: '/configuration/graph_templates/{id}',
            requirements: ['id' => '[1-9]\d*'],
            read: false,
            processor: DeleteGraphTemplateProcessor::class,
            openapi: new Model\Operation(
                summary: 'Delete a graph template',
                description: 'The services, meta services and commands using the template fall back to the default one.',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to delete graph templates'),
                    404 => new Model\Response('Graph template not found'),
                    409 => new Model\Response('The default template cannot be deleted'),
                ],
            ),
            security: 'is_granted("' . GraphTemplatePermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to delete graph templates',
        ),
    ],
)]
final class GraphTemplateResource
{
    public function __construct(
        #[ApiProperty(identifier: true, writable: false)]
        public int $id,

        public string $name,

        #[ApiProperty(description: 'How units are scaled: "k" stands for 1000 or for 1024')]
        public GraphTemplateBaseEnum $base,

        #[ApiProperty(description: 'The values below it are not drawn; null for no bound. Stored with 7 significant digits')]
        public ?float $minimumValue,

        #[ApiProperty(description: 'The template of every service, meta service and command without one of its own')]
        public bool $isDefault,

        public ?string $comment,

        #[ApiProperty(description: 'How many objects use the template as their own', writable: false)]
        public GraphTemplateUsageOutput $usage,
    ) {
    }
}
