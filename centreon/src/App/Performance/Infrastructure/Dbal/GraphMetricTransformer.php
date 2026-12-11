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

namespace App\Performance\Infrastructure\Dbal;

use App\Performance\Domain\Model\GraphMetric;
use App\Shared\Infrastructure\TransformerInterface;
use Webmozart\Assert\Assert;

/**
 * A row of the catalog of graphed metrics as a metric, with the service it belongs to. A metric without a unit has
 * an empty one.
 *
 * @implements TransformerInterface<array<string, mixed>, GraphMetric>
 */
final readonly class GraphMetricTransformer implements TransformerInterface
{
    public function __construct(
        private GraphServiceTransformer $serviceTransformer,
    ) {
    }

    /**
     * @param array<string, mixed> $from
     */
    public function transform(mixed $from): GraphMetric
    {
        Assert::numeric($from['metric_id'] ?? null, 'Column "metric_id" must be numeric.');
        Assert::string($from['metric_name'] ?? null, 'Column "metric_name" must be a string.');

        return new GraphMetric(
            id: (int) $from['metric_id'],
            name: $from['metric_name'],
            unit: is_string($from['unit_name'] ?? null) ? $from['unit_name'] : '',
            service: $this->serviceTransformer->transform($from),
        );
    }
}
