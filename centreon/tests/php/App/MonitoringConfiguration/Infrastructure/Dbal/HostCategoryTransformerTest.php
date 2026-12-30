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

use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Infrastructure\Dbal\HostCategoryTransformer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HostCategoryTransformerTest extends TestCase
{
    public function testItMapsEveryColumnAndRelation(): void
    {
        $hostCategory = (new HostCategoryTransformer())->transform([
            'hc_id' => 4,
            'hc_name' => 'linux',
            'hc_alias' => 'Linux servers',
            'hc_comment' => 'Every distribution',
            'hc_activate' => '0',
            'host_ids' => [12, 13],
            'host_template_ids' => [3],
        ]);

        self::assertSame(4, $hostCategory->id()->value);
        self::assertSame('linux', $hostCategory->name->value);
        self::assertSame('Linux servers', $hostCategory->alias?->value);
        self::assertSame('Every distribution', $hostCategory->comment?->value);
        self::assertFalse($hostCategory->isActivated);
        self::assertSame([12, 13], array_map(static fn (HostId $id): int => $id->value, $hostCategory->hostIds->toArray()));
        self::assertSame([3], array_map(static fn (HostTemplateId $id): int => $id->value, $hostCategory->hostTemplateIds->toArray()));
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
        $hostCategory = (new HostCategoryTransformer())->transform([
            'hc_id' => 4,
            'hc_name' => 'linux',
            'hc_alias' => $value,
            'hc_comment' => $value,
            'hc_activate' => '1',
        ]);

        self::assertNull($hostCategory->alias);
        self::assertNull($hostCategory->comment);
        self::assertTrue($hostCategory->isActivated);
        self::assertCount(0, $hostCategory->hostIds);
        self::assertCount(0, $hostCategory->hostTemplateIds);
    }
}
