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
use App\Reporting\Domain\Security\AvailabilityPermissionEnum;
use App\Reporting\Infrastructure\ApiPlatform\State\Availability\ListReportableResourcesProvider;

/**
 * The enabled resources the user may report on, for the pickers of Reporting > Availability: selectors, out of the
 * API documentation (ADR-0011), with no stability guarantee.
 */
#[ApiResource(
    shortName: 'ReportableResource',
    // a status's percentage of known time and alerts are null for the downtime and undetermined ones: stable output
    normalizationContext: ['skip_null_values' => false],
    operations: [
        new GetCollection(
            uriTemplate: '/reporting/availability/hosts',
            openapi: false,
            provider: ListReportableResourcesProvider::class,
            output: ResourceReferenceOutput::class,
            security: 'is_granted("' . AvailabilityPermissionEnum::CanReadHosts->value . '") or
                is_granted("' . AvailabilityPermissionEnum::CanReadServices->value . '")',
            securityMessage: 'You are not allowed to report on hosts',
        ),
        new GetCollection(
            uriTemplate: '/reporting/availability/host_groups',
            openapi: false,
            provider: ListReportableResourcesProvider::class,
            output: ResourceReferenceOutput::class,
            security: 'is_granted("' . AvailabilityPermissionEnum::CanReadHostGroups->value . '")',
            securityMessage: 'You are not allowed to report on host groups',
        ),
        new GetCollection(
            uriTemplate: '/reporting/availability/service_groups',
            openapi: false,
            provider: ListReportableResourcesProvider::class,
            output: ResourceReferenceOutput::class,
            security: 'is_granted("' . AvailabilityPermissionEnum::CanReadServiceGroups->value . '")',
            securityMessage: 'You are not allowed to report on service groups',
        ),
    ],
)]
final readonly class ReportableResourceResource
{
}
