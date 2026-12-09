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

use App\ActivityLogging\Domain\Aggregate\ResolvedTarget;
use App\ActivityLogging\Domain\Aggregate\ServiceParentTypeEnum;
use App\ActivityLogging\Domain\Aggregate\TargetName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ResolvedTargetTest extends TestCase
{
    public function testItHoldsATargetWithOrWithoutParent(): void
    {
        $withParent = new ResolvedTarget(new TargetName('cpu'), ServiceParentTypeEnum::Host, ['srv1']);
        $withoutParent = new ResolvedTarget(new TargetName('cpu'));

        self::assertSame(ServiceParentTypeEnum::Host, $withParent->parentType);
        self::assertSame(['srv1'], $withParent->parentNames);
        self::assertNull($withoutParent->parentType);
        self::assertSame([], $withoutParent->parentNames);
    }

    /**
     * @param array<string> $parentNames
     */
    #[DataProvider('provideInvalidParents')]
    public function testItRejectsAnIncompleteParent(?ServiceParentTypeEnum $parentType, array $parentNames): void
    {
        $this->expectException(\InvalidArgumentException::class);

        // @phpstan-ignore argument.type (the invalid names are the point of the test)
        new ResolvedTarget(new TargetName('cpu'), $parentType, $parentNames);
    }

    /**
     * @return iterable<string, array{?ServiceParentTypeEnum, array<string>}>
     */
    public static function provideInvalidParents(): iterable
    {
        yield 'type without names' => [ServiceParentTypeEnum::Host, []];

        yield 'names without type' => [null, ['srv1']];

        yield 'empty name' => [ServiceParentTypeEnum::Host, ['']];

        yield 'names not a list' => [ServiceParentTypeEnum::Host, [1 => 'srv1']];
    }
}
