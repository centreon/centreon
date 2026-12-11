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

namespace App\Performance\Infrastructure\ApiPlatform\Resource\Service;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\NotExposed;
use ApiPlatform\OpenApi\Model;
use App\Performance\Domain\Security\PerformanceGraphPermissionEnum;
use App\Performance\Infrastructure\ApiPlatform\State\Service\ListPerformanceServicesProvider;

/**
 * A host and service pair offered by the graph picker, see GraphService. Its id is what the status history and the
 * metric listing take, as a service id alone does not identify the pair.
 */
#[ApiResource(
    shortName: 'PerformanceService',
    operations: [
        new GetCollection(
            uriTemplate: '/monitoring/performance/services',
            openapi: new Model\Operation(
                summary: 'List the host and service pairs that have graphed metrics',
                description: 'Each item is one service on one host: "id" identifies the pair, "host_id" and '
                    . '"service_id" are the monitoring ids. Filters: host_id[in][], name[lk], host_name[lk], '
                    . 'hostgroup_id[in][], servicegroup_id[in][].',
                responses: [403 => new Model\Response('Not allowed to see performance graphs')],
            ),
            security: 'is_granted("' . PerformanceGraphPermissionEnum::CanRead->value . '")',
            securityMessage: 'You are not allowed to see performance graphs',
            itemUriTemplate: '/monitoring/performance/services/{id}',
            provider: ListPerformanceServicesProvider::class,
        ),
        // Only there to give the listed services an IRI: no such operation is served.
        new NotExposed(uriTemplate: '/monitoring/performance/services/{id}'),
    ],
)]
final readonly class PerformanceServiceResource
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public string $name,
        public int $hostId,
        public string $hostName,
        public int $serviceId,
    ) {
    }
}
