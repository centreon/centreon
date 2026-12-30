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

namespace Tests\App\MonitoringConfiguration\Domain\Aggregate\HostCategory;

use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\LinkedHostCounts;
use PHPUnit\Framework\TestCase;

final class LinkedHostCountsTest extends TestCase
{
    public function testItCountsNothingByDefault(): void
    {
        $counts = new LinkedHostCounts();

        self::assertSame(0, $counts->enabled);
        self::assertSame(0, $counts->disabled);
    }

    public function testItRejectsANegativeEnabledCount(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new LinkedHostCounts(enabled: -1);
    }

    public function testItRejectsANegativeDisabledCount(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new LinkedHostCounts(disabled: -1);
    }
}
