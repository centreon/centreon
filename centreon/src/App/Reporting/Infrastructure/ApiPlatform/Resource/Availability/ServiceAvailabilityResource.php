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
use App\Reporting\Infrastructure\ApiPlatform\State\Availability\GetServiceAvailabilityProvider;
use App\Reporting\Infrastructure\ApiPlatform\State\Availability\ListHostServicesAvailabilityProvider;
use App\Reporting\Infrastructure\ApiPlatform\State\Availability\ListServiceGroupServicesAvailabilityProvider;

/**
 * The availability of a service of a host over a reporting period: Reporting > Availability > Services.
 */
#[ApiResource(
    shortName: 'ServiceAvailability',
    // a status's percentage of known time and alerts are null for the downtime and undetermined ones: stable output
    normalizationContext: ['skip_null_values' => false],
    operations: [
        new Get(
            uriTemplate: '/reporting/availability/hosts/{hostId}/services/{serviceId}',
            requirements: ['hostId' => '[1-9]\d*', 'serviceId' => '[1-9]\d*'],
            uriVariables: [
                'hostId' => new Link(fromClass: self::class, identifiers: ['hostId']),
                'serviceId' => new Link(fromClass: self::class, identifiers: ['id']),
            ],
            provider: GetServiceAvailabilityProvider::class,
            openapi: new Model\Operation(
                tags: [AvailabilityOpenApiFactory::TAG],
                summary: 'Get the availability of a service',
                description: 'The time the service of the host spent in each status over the reporting period, with '
                    . 'the alerts it raised.',
                responses: [
                    400 => new Model\Response('Invalid reporting period'),
                    403 => new Model\Response('You are not allowed to report on services'),
                    404 => new Model\Response('Service not found'),
                ],
            ),
            security: 'is_granted("' . AvailabilityPermissionEnum::CanReadServices->value . '")',
            securityMessage: 'You are not allowed to report on services',
        ),
        new GetCollection(
            uriTemplate: '/reporting/availability/hosts/{hostId}/services',
            requirements: ['hostId' => '[1-9]\d*'],
            uriVariables: ['hostId' => new Link(fromClass: HostAvailabilityResource::class, identifiers: ['id'])],
            provider: ListHostServicesAvailabilityProvider::class,
            output: ServiceAvailabilityRowOutput::class,
            openapi: new Model\Operation(
                tags: [AvailabilityOpenApiFactory::TAG],
                summary: 'List the availability of the services of a host',
                description: 'The enabled services of the host, linked to it or to one of its host groups, that the '
                    . 'user may see, each with the time it spent in each status over the reporting period and the '
                    . 'alerts it raised. Sorting on a status sorts on its duration, thus on its percentage.',
                responses: [
                    400 => new Model\Response('Invalid reporting period, sort or filter'),
                    403 => new Model\Response('You are not allowed to report on hosts'),
                    404 => new Model\Response('Host not found'),
                ],
            ),
            security: 'is_granted("' . AvailabilityPermissionEnum::CanReadHosts->value . '") or
                is_granted("' . AvailabilityPermissionEnum::CanReadServices->value . '")',
            securityMessage: 'You are not allowed to report on hosts',
        ),
        new GetCollection(
            uriTemplate: '/reporting/availability/service_groups/{serviceGroupId}/services',
            requirements: ['serviceGroupId' => '[1-9]\d*'],
            uriVariables: ['serviceGroupId' => new Link(fromClass: ServiceGroupAvailabilityResource::class, identifiers: ['id'])],
            provider: ListServiceGroupServicesAvailabilityProvider::class,
            output: ServiceAvailabilityRowOutput::class,
            openapi: new Model\Operation(
                tags: [AvailabilityOpenApiFactory::TAG],
                summary: 'List the availability of the services of a service group',
                description: 'The enabled services of the service group, on enabled hosts, that the user may see, each '
                    . 'with the time it spent in each status over the reporting period and the alerts it raised. '
                    . 'Sorting on a status sorts on its duration, thus on its percentage.',
                responses: [
                    400 => new Model\Response('Invalid reporting period, sort or filter'),
                    403 => new Model\Response('You are not allowed to report on service groups'),
                    404 => new Model\Response('Service group not found'),
                ],
            ),
            security: 'is_granted("' . AvailabilityPermissionEnum::CanReadServiceGroups->value . '")',
            securityMessage: 'You are not allowed to report on service groups',
        ),
    ],
)]
final readonly class ServiceAvailabilityResource
{
    /**
     * @param int $hostId the host of the service, as the path names it
     * @param list<StatusAvailabilityOutput> $statuses ok, warning, critical, unknown, downtime, undetermined
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public string $name,
        #[ApiProperty(genId: false)]
        public ResourceReferenceOutput $host,
        #[ApiProperty(genId: false)]
        public ReportingPeriodOutput $period,
        #[ApiProperty(genId: false)]
        public array $statuses,
        public int $totalAlerts,
        #[ApiProperty(identifier: true, readable: false)]
        public int $hostId,
    ) {
    }
}
