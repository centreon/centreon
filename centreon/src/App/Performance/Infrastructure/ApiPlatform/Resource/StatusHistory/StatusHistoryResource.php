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

namespace App\Performance\Infrastructure\ApiPlatform\Resource\StatusHistory;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\Performance\Domain\Security\PerformanceGraphPermissionEnum;
use App\Performance\Infrastructure\ApiPlatform\State\StatusHistory\GetStatusHistoryProvider;

/**
 * The hard states of up to 300 services over one time window, to draw under their chart.
 */
#[ApiResource(
    shortName: 'PerformanceStatusHistory',
    operations: [
        new Get(
            uriTemplate: '/monitoring/performance/status_history',
            openapi: new Model\Operation(
                summary: 'Get the status history of services over a time window',
                description: 'A service the user may not see is reported exactly as a service that does not exist.',
                parameters: [
                    new Model\Parameter(
                        name: 'performance_service_id[]',
                        in: 'query',
                        description: 'Ids of the services, as /monitoring/performance/services lists them',
                        required: true,
                        schema: ['type' => 'array', 'items' => ['type' => 'integer', 'minimum' => 1], 'maxItems' => 300],
                        explode: true,
                    ),
                    new Model\Parameter(
                        name: 'start',
                        in: 'query',
                        description: 'Start of the time window, ISO 8601',
                        required: true,
                        schema: ['type' => 'string', 'format' => 'date-time'],
                    ),
                    new Model\Parameter(
                        name: 'end',
                        in: 'query',
                        description: 'End of the time window, ISO 8601, at most 400 days after the start',
                        required: true,
                        schema: ['type' => 'string', 'format' => 'date-time'],
                    ),
                ],
                responses: [
                    403 => new Model\Response('Not allowed to see performance graphs'),
                    422 => new Model\Response('Invalid time window, unknown services, or too many status changes'),
                ],
            ),
            security: 'is_granted("' . PerformanceGraphPermissionEnum::CanRead->value . '")',
            securityMessage: 'You are not allowed to see performance graphs',
            provider: GetStatusHistoryProvider::class,
        ),
    ],
)]
final readonly class StatusHistoryResource
{
    /**
     * @param list<ServiceStatusHistoryOutput> $services
     */
    public function __construct(
        // embedded as plain objects: without genId false, JSON-LD would give each one a generated @id
        #[ApiProperty(genId: false)]
        public array $services,
    ) {
    }
}
