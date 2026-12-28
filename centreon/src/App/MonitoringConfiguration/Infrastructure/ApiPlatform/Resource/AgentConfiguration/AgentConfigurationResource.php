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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\OpenApi\Model;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationTypeEnum;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\ConnectionModeEnum;
use App\MonitoringConfiguration\Domain\Security\AgentConfigurationPermissionEnum;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\AgentConfiguration\CreateAgentConfigurationProcessor;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\AgentConfiguration\DeleteAgentConfigurationProcessor;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\AgentConfiguration\GetAgentConfigurationProvider;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\AgentConfiguration\ListAgentConfigurationsProvider;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\AgentConfiguration\UnlinkAgentConfigurationPollerProcessor;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\AgentConfiguration\UpdateAgentConfigurationProcessor;

#[ApiResource(
    shortName: 'AgentConfiguration',
    operations: [
        new GetCollection(
            uriTemplate: '/configuration/agent-configurations',
            provider: ListAgentConfigurationsProvider::class,
            itemUriTemplate: '/configuration/agent-configurations/{id}',
            output: AgentConfigurationCollectionOutput::class,
            openapi: new Model\Operation(
                summary: 'List agent configurations',
                description: 'Only the configurations whose pollers are all accessible to the user.',
                responses: [
                    400 => new Model\Response('Invalid filter, sort or pagination parameter'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to list agent configurations'),
                ],
                parameters: [
                    new Model\Parameter(
                        name: 'name[lk]',
                        in: 'query',
                        description: 'Keeps the configurations whose name contains the value',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                    new Model\Parameter(
                        name: 'type[]',
                        in: 'query',
                        description: 'Keeps the configurations of one of these types',
                        required: false,
                        schema: ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['telegraf', 'centreon-agent']]],
                    ),
                    new Model\Parameter(
                        name: 'poller_id[]',
                        in: 'query',
                        description: 'Keeps the configurations linked to one of these pollers',
                        required: false,
                        schema: ['type' => 'array', 'items' => ['type' => 'integer']],
                    ),
                    new Model\Parameter(
                        name: 'sort[name]',
                        in: 'query',
                        description: 'Sort by name (default: name ascending)',
                        required: false,
                        schema: ['type' => 'string', 'enum' => ['asc', 'desc']],
                    ),
                    new Model\Parameter(
                        name: 'sort[type]',
                        in: 'query',
                        description: 'Sort by type',
                        required: false,
                        schema: ['type' => 'string', 'enum' => ['asc', 'desc']],
                    ),
                ],
            ),
            security: 'is_granted("' . AgentConfigurationPermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to list agent configurations',
        ),
        new Get(
            uriTemplate: '/configuration/agent-configurations/{id}',
            requirements: ['id' => '[1-9]\d*'],
            provider: GetAgentConfigurationProvider::class,
            openapi: new Model\Operation(
                summary: 'Get an agent configuration',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to view agent configurations'),
                    404 => new Model\Response('Agent configuration not found'),
                ],
            ),
            security: 'is_granted("' . AgentConfigurationPermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to view agent configurations',
        ),
        new Post(
            uriTemplate: '/configuration/agent-configurations',
            itemUriTemplate: '/configuration/agent-configurations/{id}',
            input: CreateAgentConfigurationInput::class,
            processor: CreateAgentConfigurationProcessor::class,
            openapi: new Model\Operation(
                summary: 'Create an agent configuration',
                description: 'The engine of the pollers is set to load the module receiving the data of the agents.',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to create agent configurations, or it is linked to the central server of a Cloud platform'),
                    409 => new Model\Response('Another agent configuration already uses this name'),
                    422 => new Model\Response('Invalid value, a poller already used or without engine configuration, or a reference that does not exist or cannot be used'),
                ],
            ),
            security: 'is_granted("' . AgentConfigurationPermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to create agent configurations',
        ),
        new Put(
            uriTemplate: '/configuration/agent-configurations/{id}',
            requirements: ['id' => '[1-9]\d*'],
            // The handler loads the configuration itself, within the scope of the user.
            read: false,
            input: UpdateAgentConfigurationInput::class,
            processor: UpdateAgentConfigurationProcessor::class,
            openapi: new Model\Operation(
                summary: 'Replace an agent configuration',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to update agent configurations, or it is linked to the central server of a Cloud platform'),
                    404 => new Model\Response('Agent configuration not found'),
                    409 => new Model\Response('Another agent configuration already uses this name'),
                    422 => new Model\Response('Invalid value, another type, a poller already used or without engine configuration, hosts the user cannot access while the poller no longer connects, or a reference that does not exist or cannot be used'),
                ],
            ),
            security: 'is_granted("' . AgentConfigurationPermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to update agent configurations',
        ),
        new Delete(
            uriTemplate: '/configuration/agent-configurations/{id}',
            requirements: ['id' => '[1-9]\d*'],
            read: false,
            processor: DeleteAgentConfigurationProcessor::class,
            openapi: new Model\Operation(
                summary: 'Delete an agent configuration',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to delete agent configurations, or it is linked to the central server of a Cloud platform'),
                    404 => new Model\Response('Agent configuration not found'),
                ],
            ),
            security: 'is_granted("' . AgentConfigurationPermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to delete agent configurations',
        ),
        new Delete(
            uriTemplate: '/configuration/agent-configurations/{id}/pollers/{pollerId}',
            uriVariables: [
                'id' => new Link(fromClass: self::class, identifiers: ['id']),
                'pollerId' => new Link(fromClass: AgentPollerOutput::class, identifiers: ['id']),
            ],
            requirements: ['id' => '[1-9]\d*', 'pollerId' => '[1-9]\d*'],
            read: false,
            processor: UnlinkAgentConfigurationPollerProcessor::class,
            openapi: new Model\Operation(
                summary: 'Remove a poller from an agent configuration',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to update agent configurations, or it is linked to the central server of a Cloud platform'),
                    404 => new Model\Response('Agent configuration not found, or not linked to this poller'),
                    409 => new Model\Response('The last poller of an agent configuration cannot be removed'),
                ],
            ),
            security: 'is_granted("' . AgentConfigurationPermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to update agent configurations',
        ),
    ],
)]
final class AgentConfigurationResource
{
    /**
     * @param list<AgentPollerOutput> $pollers
     */
    public function __construct(
        #[ApiProperty(identifier: true, writable: false)]
        public int $id,

        public string $name,

        public AgentConfigurationTypeEnum $type,

        public ConnectionModeEnum $connectionMode,

        public array $pollers,

        #[ApiProperty(description: 'The parameters of a Telegraf agent, absent for another type.')]
        public ?TelegrafConfigurationOutput $telegraf = null,

        #[ApiProperty(description: 'The parameters of a Centreon Monitoring Agent, absent for another type.')]
        public ?CentreonAgentConfigurationOutput $centreonAgent = null,
    ) {
    }
}
