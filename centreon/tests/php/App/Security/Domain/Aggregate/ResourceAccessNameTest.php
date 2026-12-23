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

namespace Tests\App\Security\Domain\Aggregate;

use App\Security\Domain\Aggregate\ResourceAccessName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ResourceAccessNameTest extends TestCase
{
    public function testItNamesTheCopies(): void
    {
        self::assertSame('Operators_2', ResourceAccessName::copyName(new ResourceAccessName('Operators'), 2));
    }

    #[DataProvider('provideInvalidLengths')]
    public function testItRefusesALengthTheColumnCannotHold(int $length): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ResourceAccessName(str_repeat('é', $length));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function provideInvalidLengths(): iterable
    {
        yield 'empty' => [0];

        yield 'too long' => [ResourceAccessName::MAX_LENGTH + 1];
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideTexts(): iterable
    {
        yield 'ampersand' => ['R&D, AT&T', false];

        yield 'accents and quotes' => ["L'équipe \"nuit\"", false];

        yield 'angle bracket' => ['a > b', true];

        yield 'line break' => ["a\nb", true];

        yield 'named entity' => ['&Lt;b', true];

        yield 'numeric entity' => ['&#60;b', true];

        yield 'hexadecimal entity' => ['&#X3c;b', true];
    }

    #[DataProvider('provideTexts')]
    public function testTheTextsTheInputsRefuse(string $text, bool $isRefused): void
    {
        self::assertSame($isRefused, preg_match(ResourceAccessName::FORBIDDEN_CHARACTERS_PATTERN, $text) === 1);
    }
}
