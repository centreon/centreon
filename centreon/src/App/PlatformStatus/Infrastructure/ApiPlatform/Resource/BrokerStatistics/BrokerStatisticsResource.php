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

namespace App\PlatformStatus\Infrastructure\ApiPlatform\Resource\BrokerStatistics;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\OpenApi\Model;
use App\PlatformStatus\Domain\Security\BrokerStatisticsPermissionEnum;
use App\PlatformStatus\Infrastructure\ApiPlatform\Resource\VisiblePollerOutput;
use App\PlatformStatus\Infrastructure\ApiPlatform\State\BrokerStatistics\GetBrokerStatisticsProvider;
use App\PlatformStatus\Infrastructure\ApiPlatform\State\ListVisiblePollersProvider;

#[ApiResource(
    shortName: 'BrokerStatistics',
    operations: [
        new GetCollection(
            uriTemplate: '/administration/broker_statistics/pollers',
            openapi: false,
            security: 'is_granted("' . BrokerStatisticsPermissionEnum::CanRead->value . '")',
            securityMessage: 'You are not allowed to view the broker statistics',
            output: VisiblePollerOutput::class,
            provider: ListVisiblePollersProvider::class,
        ),
        new Get(
            uriTemplate: '/administration/broker_statistics/{pollerId}',
            requirements: ['pollerId' => '[1-9]\d*'],
            openapi: new Model\Operation(
                summary: 'Get the statistics of the brokers of a poller',
                description: 'Those of the server that answers are live. Those of another poller are brought back every five minutes, when `is_collection_enabled` is true.',
            ),
            security: 'is_granted("' . BrokerStatisticsPermissionEnum::CanRead->value . '")',
            securityMessage: 'You are not allowed to view the broker statistics',
            provider: GetBrokerStatisticsProvider::class,
        ),
    ],
)]
final readonly class BrokerStatisticsResource
{
    /**
     * @param list<BrokerOutput> $brokers
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $pollerId,
        public string $pollerName,
        #[ApiProperty(description: 'Whether these are the brokers of the server that answers')]
        public bool $isLocal,
        #[ApiProperty(description: 'Whether the platform brings the statistics of the other pollers back')]
        public bool $isCollectionEnabled,
        #[ApiProperty(description: 'The brokers set to publish their statistics')]
        public array $brokers,
    ) {
    }
}
