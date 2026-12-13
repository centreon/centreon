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

namespace Tests\App\MonitoringConfiguration\Domain\Aggregate\Media;

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaSynchronizationSummary;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MediaSynchronizationSummaryTest extends TestCase
{
    public function testItHoldsTheCounts(): void
    {
        $summary = new MediaSynchronizationSummary(1, 2, 3, 4);

        self::assertSame(1, $summary->foldersAdded);
        self::assertSame(2, $summary->imagesAdded);
        self::assertSame(3, $summary->imagesRemoved);
        self::assertSame(4, $summary->filesSkipped);
    }

    /**
     * @return iterable<string, array{int, int, int, int}>
     */
    public static function provideNegativeCounts(): iterable
    {
        yield 'folders added' => [-1, 0, 0, 0];

        yield 'images added' => [0, -1, 0, 0];

        yield 'images removed' => [0, 0, -1, 0];

        yield 'files skipped' => [0, 0, 0, -1];
    }

    #[DataProvider('provideNegativeCounts')]
    public function testANegativeCountIsRefused(int $foldersAdded, int $imagesAdded, int $imagesRemoved, int $filesSkipped): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new MediaSynchronizationSummary($foldersAdded, $imagesAdded, $imagesRemoved, $filesSkipped);
    }
}
