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
use ApiPlatform\Metadata\Link;
use ApiPlatform\OpenApi\Model;
use App\Reporting\Domain\Security\AvailabilityPermissionEnum;
use App\Reporting\Infrastructure\ApiPlatform\OpenApi\AvailabilityOpenApiFactory;
use App\Reporting\Infrastructure\ApiPlatform\State\Availability\GetHostGroupAvailabilityProvider;

/**
 * The availability of a host group over a reporting period: Reporting > Availability > Host Groups.
 */
#[ApiResource(
    shortName: 'HostGroupAvailability',
    // a status's percentage of known time and alerts are null for the downtime and undetermined ones: stable output
    normalizationContext: ['skip_null_values' => false],
    operations: [
        new Get(
            uriTemplate: '/reporting/availability/host_groups/{hostGroupId}',
            requirements: ['hostGroupId' => '[1-9]\d*'],
            uriVariables: ['hostGroupId' => new Link(fromClass: self::class, identifiers: ['id'])],
            provider: GetHostGroupAvailabilityProvider::class,
            openapi: new Model\Operation(
                tags: [AvailabilityOpenApiFactory::TAG],
                summary: 'Get the availability of a host group',
                description: 'The availability of the average host of the group over the reporting period: each '
                    . 'status lasts the average of the times of the enabled hosts of the group that the user may see, '
                    . 'and their alerts add up. The hosts the user may not see are not counted.',
                responses: [
                    400 => new Model\Response('Invalid reporting period'),
                    403 => new Model\Response('You are not allowed to report on host groups'),
                    404 => new Model\Response('Host group not found'),
                ],
            ),
            security: 'is_granted("' . AvailabilityPermissionEnum::CanReadHostGroups->value . '")',
            securityMessage: 'You are not allowed to report on host groups',
        ),
    ],
)]
final readonly class HostGroupAvailabilityResource
{
    /**
     * @param int $memberCount the hosts averaged
     * @param list<StatusAvailabilityOutput> $statuses up, down, unreachable, downtime, undetermined
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public string $name,
        #[ApiProperty(genId: false)]
        public ReportingPeriodOutput $period,
        public int $memberCount,
        #[ApiProperty(genId: false)]
        public array $statuses,
        public int $totalAlerts,
    ) {
    }
}
