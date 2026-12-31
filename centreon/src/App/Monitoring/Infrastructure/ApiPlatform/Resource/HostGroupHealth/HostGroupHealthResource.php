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

namespace App\Monitoring\Infrastructure\ApiPlatform\Resource\HostGroupHealth;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\NotExposed;
use ApiPlatform\OpenApi\Model;
use App\Monitoring\Domain\Model\HostGroupHealth\HostHealth;
use App\Monitoring\Domain\Repository\Criteria\HostGroupHealthCriteria;
use App\Monitoring\Domain\Security\HostGroupHealthPermissionEnum;
use App\Monitoring\Infrastructure\ApiPlatform\State\HostGroupHealth\ListHostGroupHealthProvider;

#[ApiResource(
    shortName: 'HostGroupHealth',
    operations: [
        new GetCollection(
            uriTemplate: '/monitoring/host_groups/health',
            paginationEnabled: false,
            openapi: new Model\Operation(
                tags: ['Host Group Health'],
                summary: 'Read the health of host groups',
                description: 'Lists the requested host groups the user may see, ordered by name, each with the '
                    . 'counts of its hosts by colour and its hosts the most severe first, and per host its colour, '
                    . 'the counts of its services by status and its first services in problem. The colour of a host '
                    . 'is critical when it is down or unreachable, otherwise the status of its worst service in '
                    . 'problem (critical, warning, unknown), otherwise pending when the host is pending, otherwise '
                    . 'ok. With "ignore_handled_problems", a problem acknowledged or in downtime, of the host or of a '
                    . 'service, does not count in the colour. The most severe host comes first: by colour, a host '
                    . 'down before a host whose services are critical, then by the share and the number of its '
                    . 'services that count in the colour, then by name. Only the hosts and services the user may see '
                    . 'are listed and counted. A requested host group the user may not see, or that does not exist, '
                    . 'is left out; a host group without host has none. A host whose poller is stopped, or silent for '
                    . HostHealth::POLLER_ALIVE_TIMEOUT . ' seconds or more, keeps its last colour; "is_poller_running" '
                    . 'tells it apart.',
                parameters: [
                    new Model\Parameter(
                        name: 'host_group_id[]',
                        in: 'query',
                        description: 'The host groups to read, at most ' . HostGroupHealthCriteria::MAX_HOST_GROUPS,
                        required: true,
                        schema: ['type' => 'array', 'items' => ['type' => 'integer', 'minimum' => 1], 'maxItems' => HostGroupHealthCriteria::MAX_HOST_GROUPS],
                        explode: true,
                    ),
                    new Model\Parameter(
                        name: 'ignore_handled_problems',
                        in: 'query',
                        description: 'Whether a problem acknowledged or in downtime is left out of the colours',
                        required: false,
                        schema: ['type' => 'boolean', 'default' => false],
                    ),
                    new Model\Parameter(
                        name: 'host_limit',
                        in: 'query',
                        description: 'At most this many hosts listed per host group; "total_hosts" still counts them all',
                        required: false,
                        schema: ['type' => 'integer', 'minimum' => 1, 'maximum' => HostGroupHealthCriteria::MAX_HOSTS_PER_GROUP, 'default' => HostGroupHealthCriteria::MAX_HOSTS_PER_GROUP],
                    ),
                ],
                responses: [
                    400 => new Model\Response('Missing or invalid host group ids, invalid host limit or invalid ignore_handled_problems'),
                ],
            ),
            security: 'is_granted("' . HostGroupHealthPermissionEnum::CanRead->value . '")',
            securityMessage: 'You are not allowed to read the health of host groups',
            itemUriTemplate: '/monitoring/host_groups/{id}/health',
            provider: ListHostGroupHealthProvider::class,
        ),
        // Gives the listed host groups their IRI (@id): replace it with a real Get, never just remove it.
        new NotExposed(uriTemplate: '/monitoring/host_groups/{id}/health'),
    ],
)]
final readonly class HostGroupHealthResource
{
    /**
     * @param list<HostHealthOutput> $hosts
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public string $name,
        #[ApiProperty(description: 'How many hosts of the group the user may see, listed or not')]
        public int $totalHosts,
        #[ApiProperty(description: 'How many hosts of the group the user may see are of each colour, listed or not', genId: false)]
        public HostCountsOutput $hostCounts,
        #[ApiProperty(description: 'The hosts of the group, the most severe first, up to the host limit', genId: false)]
        public array $hosts,
        #[ApiProperty(description: 'How many hosts of the group the user may see are on a poller that is not running, listed or not')]
        public int $hostsOnStoppedPoller,
    ) {
    }
}
