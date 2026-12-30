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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\HostCategory;

use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategory;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryAlias;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryId;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryName;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\HostCategory\HostCategoryCollectionTransformer;
use PHPUnit\Framework\TestCase;

final class HostCategoryCollectionTransformerTest extends TestCase
{
    public function testItMapsTheOwnColumnsAndLeavesTheCountsAtZero(): void
    {
        $output = (new HostCategoryCollectionTransformer())->transform(new HostCategory(
            new HostCategoryId(4),
            new HostCategoryName('linux'),
            alias: new HostCategoryAlias('Linux servers'),
            isActivated: false,
        ));

        self::assertSame(4, $output->id);
        self::assertSame('linux', $output->name);
        self::assertSame('Linux servers', $output->alias);
        self::assertFalse($output->activated);
        self::assertSame(0, $output->enabledHostsCount);
        self::assertSame(0, $output->disabledHostsCount);
    }
}
