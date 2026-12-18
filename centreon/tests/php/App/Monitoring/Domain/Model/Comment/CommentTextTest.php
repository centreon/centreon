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

namespace Tests\App\Monitoring\Domain\Model\Comment;

use App\Monitoring\Domain\Model\Comment\CommentText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CommentTextTest extends TestCase
{
    public function testItKeepsTheTextTrimmed(): void
    {
        self::assertSame('Disk replaced, back at 9am', (new CommentText("  Disk replaced, back at 9am \n"))->value);
    }

    public function testItAcceptsAnyPrintableCharacter(): void
    {
        $text = 'Façade: ticket #42; owner <ops> & "night" shift ✓';

        self::assertSame($text, (new CommentText($text))->value);
    }

    public function testItAcceptsTheMaximumLengthCountedInCharacters(): void
    {
        $text = str_repeat('é', CommentText::MAX_LENGTH);

        self::assertSame($text, (new CommentText($text))->value);
    }

    public function testItRejectsATextLongerThanTheMaximum(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new CommentText(str_repeat('a', CommentText::MAX_LENGTH + 1));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideEmptyTexts(): iterable
    {
        yield 'empty' => [''];

        yield 'blank' => [" \t\n "];
    }

    #[DataProvider('provideEmptyTexts')]
    public function testItRejectsAnEmptyText(string $text): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new CommentText($text);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideTextsWithAControlCharacter(): iterable
    {
        yield 'line feed' => ["first line\nADD_HOST_COMMENT;other;1;me;smuggled"];

        yield 'carriage return' => ["first\rsecond"];

        yield 'tabulation' => ["first\tsecond"];

        yield 'null byte' => ["first\0second"];

        yield 'escape' => ["first\e[31msecond"];

        yield 'delete' => ["first\x7Fsecond"];

        // The pattern cannot be matched against invalid UTF-8: the check must not let it through.
        yield 'line feed after an invalid UTF-8 byte' => ["first\xFF\nsecond"];
    }

    #[DataProvider('provideTextsWithAControlCharacter')]
    public function testItRejectsAControlCharacterInsideTheText(string $text): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new CommentText($text);
    }
}
