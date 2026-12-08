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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Dbal;

use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceTemplatePair;
use App\MonitoringConfiguration\Infrastructure\Dbal\ServiceGroupTransformer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ServiceGroupTransformerTest extends TestCase
{
    public function testItMapsEveryColumnAndRelation(): void
    {
        $serviceGroup = (new ServiceGroupTransformer())->transform([
            'sg_id' => 4,
            'sg_name' => 'web sg',
            'sg_alias' => 'Web services',
            'sg_comment' => 'Front web',
            'geo_coords' => '48.85,2.35',
            'sg_activate' => '0',
            'services' => [['host_id' => 12, 'service_id' => 340]],
            'service_templates' => [['host_id' => 3, 'service_id' => 10]],
        ]);

        self::assertSame(4, $serviceGroup->id()->value);
        self::assertSame('web sg', $serviceGroup->name->value);
        self::assertSame('Web services', $serviceGroup->alias?->value);
        self::assertSame('Front web', $serviceGroup->comment?->value);
        self::assertSame('48.85,2.35', $serviceGroup->geoCoordinates);
        self::assertFalse($serviceGroup->isActivated);
        self::assertSame(
            [[12, 340]],
            array_map(static fn (HostServicePair $pair): array => [$pair->hostId->value, $pair->serviceId->value], $serviceGroup->services->toArray()),
        );
        self::assertSame(
            [[3, 10]],
            array_map(
                static fn (ServiceTemplatePair $pair): array => [$pair->hostTemplateId->value, $pair->serviceTemplateId->value],
                $serviceGroup->serviceTemplates->toArray(),
            ),
        );
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function provideUnsetValues(): iterable
    {
        yield 'NULL' => [null];

        yield 'empty' => [''];
    }

    #[DataProvider('provideUnsetValues')]
    public function testAnEmptyOptionalColumnReadsAsUnset(?string $value): void
    {
        $serviceGroup = (new ServiceGroupTransformer())->transform([
            'sg_id' => 4,
            'sg_name' => 'web',
            'sg_alias' => $value,
            'sg_comment' => $value,
            'geo_coords' => $value,
            'sg_activate' => '1',
        ]);

        self::assertNull($serviceGroup->alias);
        self::assertNull($serviceGroup->comment);
        self::assertNull($serviceGroup->geoCoordinates);
        self::assertTrue($serviceGroup->isActivated);
        self::assertCount(0, $serviceGroup->services);
        self::assertCount(0, $serviceGroup->serviceTemplates);
    }

    public function testStoredCoordinatesAreKeptAsTheyAreEvenWhenInvalid(): void
    {
        $serviceGroup = (new ServiceGroupTransformer())->transform(['sg_id' => 4, 'sg_name' => 'web', 'geo_coords' => 'not a position']);

        self::assertSame('not a position', $serviceGroup->geoCoordinates);
    }
}
