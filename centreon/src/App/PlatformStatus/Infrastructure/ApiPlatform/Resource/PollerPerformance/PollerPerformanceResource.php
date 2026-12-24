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

namespace App\PlatformStatus\Infrastructure\ApiPlatform\Resource\PollerPerformance;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\PlatformStatus\Domain\Security\PollerPerformancePermissionEnum;
use App\PlatformStatus\Infrastructure\ApiPlatform\State\PollerPerformance\GetPollerPerformanceProvider;

#[ApiResource(
    shortName: 'PollerPerformance',
    operations: [
        new Get(
            uriTemplate: '/administration/poller_performance',
            openapi: new Model\Operation(
                summary: 'Get the activity of the pollers, and the map of their brokers',
                description: 'The map tells where the monitoring data goes, from the configuration of the brokers, and the state of each link, from their statistics.',
            ),
            security: 'is_granted("' . PollerPerformancePermissionEnum::CanRead->value . '")',
            securityMessage: 'You are not allowed to view the performance of the pollers',
            provider: GetPollerPerformanceProvider::class,
        ),
    ],
)]
final readonly class PollerPerformanceResource
{
    /**
     * @param list<PollerActivityOutput> $pollers
     * @param list<MapNodeOutput> $nodes
     * @param list<MapLinkOutput> $links
     */
    public function __construct(
        #[ApiProperty(description: 'Whether the platform brings the statistics of the brokers of the other pollers back')]
        public bool $isCollectionEnabled,
        #[ApiProperty(description: 'The active pollers the user may see')]
        public array $pollers,
        public array $nodes,
        public array $links,
    ) {
    }
}
