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

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\OpenApi\Model;
use App\Reporting\Domain\Security\AvailabilityPermissionEnum;
use App\Reporting\Infrastructure\ApiPlatform\OpenApi\AvailabilityOpenApiFactory;
use App\Reporting\Infrastructure\ApiPlatform\State\Availability\ListDailyAvailabilityProvider;

/**
 * The availability of a resource day by day over a reporting period, as archived: for a timeline, a heatmap or a
 * chart. Only the reporting days archived are listed, oldest first; a day's percentages are shares of the time the
 * archive holds for it. A group's day is its average member that day: each status lasts the average of the times of
 * the members archived that day, and their alerts add up.
 */
#[ApiResource(
    shortName: 'DailyAvailability',
    // a status's percentage of known time and alerts are null for the downtime and undetermined ones: stable output
    normalizationContext: ['skip_null_values' => false],
    operations: [
        new GetCollection(
            uriTemplate: '/reporting/availability/hosts/{hostId}/days',
            requirements: ['hostId' => '[1-9]\d*'],
            uriVariables: ['hostId' => new Link(fromClass: HostAvailabilityResource::class, identifiers: ['id'])],
            paginationEnabled: false,
            output: DailyAvailabilityOutput::class,
            provider: ListDailyAvailabilityProvider::class,
            openapi: new Model\Operation(
                tags: [AvailabilityOpenApiFactory::TAG],
                summary: 'List the availability of a host day by day',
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
            uriTemplate: '/reporting/availability/hosts/{hostId}/services/{serviceId}/days',
            requirements: ['hostId' => '[1-9]\d*', 'serviceId' => '[1-9]\d*'],
            uriVariables: [
                'hostId' => new Link(fromClass: ServiceAvailabilityResource::class, identifiers: ['hostId']),
                'serviceId' => new Link(fromClass: ServiceAvailabilityResource::class, identifiers: ['id']),
            ],
            paginationEnabled: false,
            output: DailyAvailabilityOutput::class,
            provider: ListDailyAvailabilityProvider::class,
            openapi: new Model\Operation(
                tags: [AvailabilityOpenApiFactory::TAG],
                summary: 'List the availability of a service day by day',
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
            uriTemplate: '/reporting/availability/host_groups/{hostGroupId}/days',
            requirements: ['hostGroupId' => '[1-9]\d*'],
            uriVariables: ['hostGroupId' => new Link(fromClass: HostGroupAvailabilityResource::class, identifiers: ['id'])],
            paginationEnabled: false,
            output: DailyAvailabilityOutput::class,
            provider: ListDailyAvailabilityProvider::class,
            openapi: new Model\Operation(
                tags: [AvailabilityOpenApiFactory::TAG],
                summary: 'List the availability of a host group day by day',
                responses: [
                    400 => new Model\Response('Invalid reporting period'),
                    403 => new Model\Response('You are not allowed to report on host groups'),
                    404 => new Model\Response('Host group not found'),
                ],
            ),
            security: 'is_granted("' . AvailabilityPermissionEnum::CanReadHostGroups->value . '")',
            securityMessage: 'You are not allowed to report on host groups',
        ),
        new GetCollection(
            uriTemplate: '/reporting/availability/service_groups/{serviceGroupId}/days',
            requirements: ['serviceGroupId' => '[1-9]\d*'],
            uriVariables: ['serviceGroupId' => new Link(fromClass: ServiceGroupAvailabilityResource::class, identifiers: ['id'])],
            paginationEnabled: false,
            output: DailyAvailabilityOutput::class,
            provider: ListDailyAvailabilityProvider::class,
            openapi: new Model\Operation(
                tags: [AvailabilityOpenApiFactory::TAG],
                summary: 'List the availability of a service group day by day',
                responses: [
                    400 => new Model\Response('Invalid reporting period'),
                    403 => new Model\Response('You are not allowed to report on service groups'),
                    404 => new Model\Response('Service group not found'),
                ],
            ),
            security: 'is_granted("' . AvailabilityPermissionEnum::CanReadServiceGroups->value . '")',
            securityMessage: 'You are not allowed to report on service groups',
        ),
    ],
)]
final readonly class DailyAvailabilityResource
{
}
