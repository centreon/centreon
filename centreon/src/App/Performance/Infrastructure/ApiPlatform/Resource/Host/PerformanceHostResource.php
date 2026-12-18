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

namespace App\Performance\Infrastructure\ApiPlatform\Resource\Host;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\NotExposed;
use ApiPlatform\OpenApi\Model;
use App\Performance\Domain\Security\PerformanceGraphPermissionEnum;
use App\Performance\Infrastructure\ApiPlatform\State\Host\ListPerformanceHostsProvider;

/**
 * A host offered by the graph picker: one with at least one metric the user may see.
 */
#[ApiResource(
    shortName: 'PerformanceHost',
    operations: [
        new GetCollection(
            uriTemplate: '/monitoring/performance/hosts',
            openapi: new Model\Operation(
                summary: 'List the hosts that have graphed metrics',
                description: 'Only hosts with at least one metric the user may see, through their resource access. '
                    . 'Filters: name[lk], hostgroup_id[in][], servicegroup_id[in][].',
                responses: [403 => new Model\Response('Not allowed to see performance graphs')],
            ),
            security: 'is_granted("' . PerformanceGraphPermissionEnum::CanRead->value . '")',
            securityMessage: 'You are not allowed to see performance graphs',
            itemUriTemplate: '/monitoring/performance/hosts/{id}',
            provider: ListPerformanceHostsProvider::class,
        ),
        // Only there to give the listed hosts an IRI: no such operation is served.
        new NotExposed(uriTemplate: '/monitoring/performance/hosts/{id}'),
    ],
)]
final readonly class PerformanceHostResource
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public string $name,
    ) {
    }
}
