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

namespace App\PlatformStatus\Infrastructure\ApiPlatform\Resource\EngineStatistics;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\OpenApi\Model;
use App\PlatformStatus\Domain\Security\EngineStatisticsPermissionEnum;
use App\PlatformStatus\Infrastructure\ApiPlatform\Resource\VisiblePollerOutput;
use App\PlatformStatus\Infrastructure\ApiPlatform\State\EngineStatistics\GetEngineStatisticsProvider;
use App\PlatformStatus\Infrastructure\ApiPlatform\State\ListVisiblePollersProvider;
use Symfony\Component\Validator\Constraints as Assert;

#[ApiResource(
    shortName: 'EngineStatistics',
    operations: [
        new GetCollection(
            uriTemplate: '/administration/engine_statistics/pollers',
            openapi: false,
            security: 'is_granted("' . EngineStatisticsPermissionEnum::CanRead->value . '")',
            securityMessage: 'You are not allowed to view the engine statistics',
            output: VisiblePollerOutput::class,
            provider: ListVisiblePollersProvider::class,
        ),
        new Get(
            uriTemplate: '/administration/engine_statistics/{pollerId}',
            requirements: ['pollerId' => '[1-9]\d*'],
            parameters: [
                'start' => new QueryParameter(
                    schema: ['type' => 'string', 'format' => 'date-time'],
                    description: 'Start of the period, in ISO 8601: 2026-10-05T10:00:00Z',
                    required: true,
                    constraints: [new Assert\NotBlank(), new Assert\DateTime(\DateTimeInterface::ATOM)],
                ),
                'end' => new QueryParameter(
                    schema: ['type' => 'string', 'format' => 'date-time'],
                    description: 'End of the period, in ISO 8601: 2026-10-05T10:00:00Z',
                    required: true,
                    constraints: [new Assert\NotBlank(), new Assert\DateTime(\DateTimeInterface::ATOM)],
                ),
            ],
            openapi: new Model\Operation(
                summary: 'Get the statistics of the engine of a poller',
                description: 'Its activity over a period, measured every five minutes and averaged over a longer time when the period is long. The period lasts five years at most.',
            ),
            security: 'is_granted("' . EngineStatisticsPermissionEnum::CanRead->value . '")',
            securityMessage: 'You are not allowed to view the engine statistics',
            provider: GetEngineStatisticsProvider::class,
        ),
    ],
)]
final readonly class EngineStatisticsResource
{
    /**
     * @param list<\DateTimeImmutable> $times
     * @param list<EngineChartOutput> $charts
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $pollerId,
        public string $pollerName,
        #[ApiProperty(description: 'When the values of the charts were measured')]
        public array $times,
        #[ApiProperty(description: 'Only those there are measures for')]
        public array $charts,
    ) {
    }
}
