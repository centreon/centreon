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

namespace App\Reporting\Infrastructure\ApiPlatform\Resource\Availability;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\OpenApi\Model;
use App\Reporting\Domain\Security\AvailabilityPermissionEnum;
use App\Reporting\Infrastructure\ApiPlatform\OpenApi\AvailabilityOpenApiFactory;
use App\Reporting\Infrastructure\ApiPlatform\State\Availability\GetHostAvailabilityProvider;
use App\Reporting\Infrastructure\ApiPlatform\State\Availability\ListHostGroupHostsAvailabilityProvider;

/**
 * The availability of a host over a reporting period: Reporting > Availability > Hosts.
 */
#[ApiResource(
    shortName: 'HostAvailability',
    // a status's percentage of known time and alerts are null for the downtime and undetermined ones: stable output
    normalizationContext: ['skip_null_values' => false],
    operations: [
        new Get(
            uriTemplate: '/reporting/availability/hosts/{hostId}',
            requirements: ['hostId' => '[1-9]\d*'],
            uriVariables: ['hostId' => new Link(fromClass: self::class, identifiers: ['id'])],
            provider: GetHostAvailabilityProvider::class,
            openapi: new Model\Operation(
                tags: [AvailabilityOpenApiFactory::TAG],
                summary: 'Get the availability of a host',
                description: 'The time the host spent in each status over the reporting period, with the alerts it '
                    . 'raised, and the availability of its average service: each status lasts the average of the '
                    . 'times of the enabled services of the host that the user may see.',
                responses: [
                    400 => new Model\Response('Invalid reporting period'),
                    403 => new Model\Response('You are not allowed to report on hosts'),
                    404 => new Model\Response('Host not found'),
                ],
            ),
            security: 'is_granted("' . AvailabilityPermissionEnum::CanReadHosts->value . '")',
            securityMessage: 'You are not allowed to report on hosts',
        ),
        new GetCollection(
            uriTemplate: '/reporting/availability/host_groups/{hostGroupId}/hosts',
            requirements: ['hostGroupId' => '[1-9]\d*'],
            uriVariables: ['hostGroupId' => new Link(fromClass: HostGroupAvailabilityResource::class, identifiers: ['id'])],
            provider: ListHostGroupHostsAvailabilityProvider::class,
            output: HostAvailabilityRowOutput::class,
            openapi: new Model\Operation(
                tags: [AvailabilityOpenApiFactory::TAG],
                summary: 'List the availability of the hosts of a host group',
                description: 'The enabled hosts of the host group that the user may see, each with the time it spent '
                    . 'in each status over the reporting period and the alerts it raised. Sorting on a status sorts on '
                    . 'its duration, thus on its percentage.',
                responses: [
                    400 => new Model\Response('Invalid reporting period, sort or filter'),
                    403 => new Model\Response('You are not allowed to report on host groups'),
                    404 => new Model\Response('Host group not found'),
                ],
            ),
            security: 'is_granted("' . AvailabilityPermissionEnum::CanReadHostGroups->value . '")',
            securityMessage: 'You are not allowed to report on host groups',
        ),
    ],
)]
final readonly class HostAvailabilityResource
{
    /**
     * @param list<StatusAvailabilityOutput> $statuses up, down, unreachable, downtime, undetermined
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public string $name,
        #[ApiProperty(genId: false)]
        public ReportingPeriodOutput $period,
        #[ApiProperty(genId: false)]
        public array $statuses,
        public int $totalAlerts,
        #[ApiProperty(genId: false)]
        public MembersAvailabilityOutput $services,
    ) {
    }
}
