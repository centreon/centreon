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

namespace App\Performance\Infrastructure\ApiPlatform\Resource\Data;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\Performance\Domain\Model\SamplingIntervalEnum;
use App\Performance\Domain\Security\PerformanceGraphPermissionEnum;
use App\Performance\Infrastructure\ApiPlatform\State\Data\GetPerformanceDataProvider;

/**
 * The series of up to 300 metrics over one time window, in the shape the @centreon/ui LineChart draws. Its query
 * string is read and validated as a whole by the provider, so every parameter is checked before any is used.
 */
#[ApiResource(
    shortName: 'PerformanceData',
    operations: [
        new Get(
            uriTemplate: '/monitoring/performance/data',
            openapi: new Model\Operation(
                summary: 'Get the series of metrics over a time window',
                description: 'The query is validated as a whole by the provider. A metric the user may not see is '
                    . 'reported exactly as a metric that does not exist.',
                parameters: [
                    new Model\Parameter(
                        name: 'metric_id[]',
                        in: 'query',
                        description: 'Ids of the metrics to draw, as /monitoring/performance/metrics lists them',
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
                    new Model\Parameter(
                        name: 'interval',
                        in: 'query',
                        description: 'Width of the time buckets the series are resampled to; auto keeps the resolution '
                            . 'rrdtool returns, as does a bucket no wider than it',
                        schema: ['type' => 'string', 'enum' => SamplingIntervalEnum::VALUES, 'default' => 'auto'],
                    ),
                    new Model\Parameter(
                        name: 'aggregation',
                        in: 'query',
                        description: 'How the values of a bucket are combined. The statistics of each metric stay '
                            . 'those of the full resolution.',
                        schema: ['type' => 'string', 'enum' => ['avg', 'min', 'max'], 'default' => 'avg'],
                    ),
                    new Model\Parameter(
                        name: 'timezone',
                        in: 'query',
                        description: 'IANA time zone in which buckets of a day start at midnight and buckets of a week '
                            . 'on Monday',
                        schema: ['type' => 'string', 'default' => 'UTC', 'example' => 'Europe/Paris'],
                    ),
                ],
                responses: [
                    403 => new Model\Response('Not allowed to see performance graphs'),
                    422 => new Model\Response('Invalid time window, or unknown metrics'),
                    503 => new Model\Response('The stored performance data could not be read: rrdtool failed'),
                ],
            ),
            security: 'is_granted("' . PerformanceGraphPermissionEnum::CanRead->value . '")',
            securityMessage: 'You are not allowed to see performance graphs',
            provider: GetPerformanceDataProvider::class,
        ),
    ],
)]
final readonly class PerformanceDataResource
{
    /**
     * @param 1000|1024 $base
     * @param ?int $step seconds between two time steps (nominal for buckets of a day or a week), null with fewer
     *                   than two
     * @param list<string> $times ISO 8601 time steps, shared by every series
     * @param list<PerformanceDataMetricOutput> $metrics
     */
    public function __construct(
        public int $base,
        public ?int $step,
        public array $times,
        // embedded as plain objects: without genId false, JSON-LD would give each one a generated @id
        #[ApiProperty(genId: false)]
        public array $metrics,
    ) {
    }
}
