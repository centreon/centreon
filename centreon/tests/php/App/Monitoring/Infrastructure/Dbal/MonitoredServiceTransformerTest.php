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

namespace Tests\App\Monitoring\Infrastructure\Dbal;

use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Monitoring\Infrastructure\Dbal\MonitoredServiceTransformer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MonitoredServiceTransformerTest extends TestCase
{
    /**
     * @return iterable<string, array{string|null, string|null}>
     */
    public static function provideDisplayNames(): iterable
    {
        yield 'set' => ['Total traffic', 'Total traffic'];

        yield 'empty' => ['', null];

        yield 'unset' => [null, null];
    }

    #[DataProvider('provideDisplayNames')]
    public function testItBuildsAServiceFromTheRow(?string $displayName, ?string $expectedDisplayName): void
    {
        self::assertEquals(
            new MonitoredResource(new MonitoredResourceId(12, 34), '_Module_Meta', 'meta_3', pollerId: 1, serviceDisplayName: $expectedDisplayName),
            (new MonitoredServiceTransformer())->transform([
                'host_id' => 12,
                'service_id' => '34',
                'description' => 'meta_3',
                'display_name' => $displayName,
                'host_name' => '_Module_Meta',
                'instance_id' => '1',
            ]),
        );
    }
}
