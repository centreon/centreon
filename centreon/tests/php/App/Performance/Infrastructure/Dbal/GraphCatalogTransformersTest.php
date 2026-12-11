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

namespace Tests\App\Performance\Infrastructure\Dbal;

use App\Performance\Infrastructure\Dbal\GraphHostTransformer;
use App\Performance\Infrastructure\Dbal\GraphMetricTransformer;
use App\Performance\Infrastructure\Dbal\GraphServiceTransformer;
use PHPUnit\Framework\TestCase;

/**
 * The rows of the metric catalog as domain objects, and a malformed row refused.
 */
final class GraphCatalogTransformersTest extends TestCase
{
    public function testAMetricRowGivesTheMetricAndItsService(): void
    {
        $metric = (new GraphMetricTransformer(new GraphServiceTransformer()))->transform([
            'metric_id' => '21',
            'metric_name' => 'rta',
            'unit_name' => null,
            'index_id' => '5',
            'host_id' => '2',
            'host_name' => '_Module_Meta',
            'service_id' => '9',
            'service_name' => 'Global traffic',
        ]);

        self::assertSame(21, $metric->id);
        self::assertSame('', $metric->unit);
        self::assertSame(5, $metric->service->id);
        self::assertSame('_Module_Meta', $metric->service->hostName);
        self::assertSame('Global traffic', $metric->service->name);
    }

    public function testAHostRowGivesTheHost(): void
    {
        $host = (new GraphHostTransformer())->transform(['host_id' => 2, 'host_name' => 'web-01']);

        self::assertSame(2, $host->id);
        self::assertSame('web-01', $host->name);
    }

    public function testARowMissingAColumnThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new GraphServiceTransformer())->transform(['index_id' => 5, 'host_id' => 2, 'host_name' => 'web-01']);
    }
}
