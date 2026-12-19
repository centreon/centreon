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
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Link;
use ApiPlatform\OpenApi\Model;
use App\Reporting\Domain\Security\AvailabilityPermissionEnum;
use App\Reporting\Infrastructure\ApiPlatform\OpenApi\AvailabilityOpenApiFactory;
use App\Reporting\Infrastructure\ApiPlatform\State\Availability\ExportAvailabilityProvider;

/**
 * A report as a CSV file, as the legacy pages exported it: the resource and the period, the availability, the
 * members (the services of a host, the hosts or services of a group), then the days.
 */
#[ApiResource(
    shortName: 'AvailabilityExport',
    operations: [
        new Get(
            uriTemplate: '/reporting/availability/hosts/{hostId}/export',
            requirements: ['hostId' => '[1-9]\d*'],
            uriVariables: ['hostId' => new Link(fromClass: HostAvailabilityResource::class, identifiers: ['id'])],
            outputFormats: ['csv' => ['text/csv']],
            provider: ExportAvailabilityProvider::class,
            openapi: new Model\Operation(
                tags: [AvailabilityOpenApiFactory::TAG],
                summary: 'Export the availability of a host as CSV',
                responses: [
                    200 => new Model\Response('The report', new \ArrayObject(['text/csv' => ['schema' => ['type' => 'string']]])),
                    400 => new Model\Response('Invalid reporting period'),
                    403 => new Model\Response('You are not allowed to report on hosts'),
                    404 => new Model\Response('Host not found'),
                ],
            ),
            security: 'is_granted("' . AvailabilityPermissionEnum::CanReadHosts->value . '")',
            securityMessage: 'You are not allowed to report on hosts',
        ),
        new Get(
            uriTemplate: '/reporting/availability/hosts/{hostId}/services/{serviceId}/export',
            requirements: ['hostId' => '[1-9]\d*', 'serviceId' => '[1-9]\d*'],
            uriVariables: [
                'hostId' => new Link(fromClass: ServiceAvailabilityResource::class, identifiers: ['hostId']),
                'serviceId' => new Link(fromClass: ServiceAvailabilityResource::class, identifiers: ['id']),
            ],
            outputFormats: ['csv' => ['text/csv']],
            provider: ExportAvailabilityProvider::class,
            openapi: new Model\Operation(
                tags: [AvailabilityOpenApiFactory::TAG],
                summary: 'Export the availability of a service as CSV',
                responses: [
                    200 => new Model\Response('The report', new \ArrayObject(['text/csv' => ['schema' => ['type' => 'string']]])),
                    400 => new Model\Response('Invalid reporting period'),
                    403 => new Model\Response('You are not allowed to report on services'),
                    404 => new Model\Response('Service not found'),
                ],
            ),
            security: 'is_granted("' . AvailabilityPermissionEnum::CanReadServices->value . '")',
            securityMessage: 'You are not allowed to report on services',
        ),
        new Get(
            uriTemplate: '/reporting/availability/host_groups/{hostGroupId}/export',
            requirements: ['hostGroupId' => '[1-9]\d*'],
            uriVariables: ['hostGroupId' => new Link(fromClass: HostGroupAvailabilityResource::class, identifiers: ['id'])],
            outputFormats: ['csv' => ['text/csv']],
            provider: ExportAvailabilityProvider::class,
            openapi: new Model\Operation(
                tags: [AvailabilityOpenApiFactory::TAG],
                summary: 'Export the availability of a host group as CSV',
                responses: [
                    200 => new Model\Response('The report', new \ArrayObject(['text/csv' => ['schema' => ['type' => 'string']]])),
                    400 => new Model\Response('Invalid reporting period'),
                    403 => new Model\Response('You are not allowed to report on host groups'),
                    404 => new Model\Response('Host group not found'),
                ],
            ),
            security: 'is_granted("' . AvailabilityPermissionEnum::CanReadHostGroups->value . '")',
            securityMessage: 'You are not allowed to report on host groups',
        ),
        new Get(
            uriTemplate: '/reporting/availability/service_groups/{serviceGroupId}/export',
            requirements: ['serviceGroupId' => '[1-9]\d*'],
            uriVariables: ['serviceGroupId' => new Link(fromClass: ServiceGroupAvailabilityResource::class, identifiers: ['id'])],
            outputFormats: ['csv' => ['text/csv']],
            provider: ExportAvailabilityProvider::class,
            openapi: new Model\Operation(
                tags: [AvailabilityOpenApiFactory::TAG],
                summary: 'Export the availability of a service group as CSV',
                responses: [
                    200 => new Model\Response('The report', new \ArrayObject(['text/csv' => ['schema' => ['type' => 'string']]])),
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
final readonly class AvailabilityExportResource
{
}
