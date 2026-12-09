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

namespace Tests\App\ActivityLogging\Domain\Aggregate;

use App\ActivityLogging\Domain\Aggregate\ServiceParent;
use App\ActivityLogging\Domain\Aggregate\ServiceParentTypeEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ServiceParentTest extends TestCase
{
    public function testItHoldsTheParentIds(): void
    {
        $parent = new ServiceParent(ServiceParentTypeEnum::HostGroup, [5, 6]);

        self::assertSame(ServiceParentTypeEnum::HostGroup, $parent->type);
        self::assertSame([5, 6], $parent->ids);
    }

    /**
     * @param array<int> $ids
     */
    #[DataProvider('provideInvalidIds')]
    public function testItRejectsInvalidIds(array $ids): void
    {
        $this->expectException(\InvalidArgumentException::class);

        // @phpstan-ignore argument.type (the invalid ids are the point of the test)
        new ServiceParent(ServiceParentTypeEnum::Host, $ids);
    }

    /**
     * @return iterable<string, array{array<int>}>
     */
    public static function provideInvalidIds(): iterable
    {
        yield 'no id' => [[]];

        yield 'not a list' => [[1 => 5]];

        yield 'zero' => [[5, 0]];

        yield 'negative' => [[-1]];
    }
}
