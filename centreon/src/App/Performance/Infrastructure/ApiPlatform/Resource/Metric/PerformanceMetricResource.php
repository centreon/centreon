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

namespace App\Performance\Infrastructure\ApiPlatform\Resource\Metric;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\NotExposed;
use ApiPlatform\OpenApi\Model;
use App\Performance\Domain\Security\PerformanceGraphPermissionEnum;
use App\Performance\Infrastructure\ApiPlatform\State\Metric\ListPerformanceMetricsProvider;

/**
 * A metric the user may draw, with the host and service pair it belongs to. Its id is what the data and saved graph
 * operations take.
 */
#[ApiResource(
    shortName: 'PerformanceMetric',
    operations: [
        new GetCollection(
            uriTemplate: '/monitoring/performance/metrics',
            openapi: new Model\Operation(
                summary: 'List graphed metrics',
                description: 'Filters: id[in][], performance_service_id[in][] (the "id" of /monitoring/performance/services), '
                    . 'host_id[in][], name[lk], host_name[lk], service_name[lk], hostgroup_id[in][], '
                    . 'servicegroup_id[in][], resource[in][] (at most 50 exact names: "<host>" for every service of the '
                    . 'host, or "<host>;<service>", split on the first ";"; a meta service is named by its host '
                    . '_Module_Meta and either its name or its description meta_<id>).',
                responses: [403 => new Model\Response('Not allowed to see performance graphs')],
            ),
            security: 'is_granted("' . PerformanceGraphPermissionEnum::CanRead->value . '")',
            securityMessage: 'You are not allowed to see performance graphs',
            itemUriTemplate: '/monitoring/performance/metrics/{id}',
            provider: ListPerformanceMetricsProvider::class,
        ),
        // Only there to give the listed metrics an IRI: no such operation is served.
        new NotExposed(uriTemplate: '/monitoring/performance/metrics/{id}'),
    ],
)]
final readonly class PerformanceMetricResource
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public string $name,
        public string $unit,
        public int $performanceServiceId,
        public int $hostId,
        public string $hostName,
        public int $serviceId,
        public string $serviceName,
    ) {
    }
}
