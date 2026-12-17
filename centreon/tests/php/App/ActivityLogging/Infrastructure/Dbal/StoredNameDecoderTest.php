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

namespace Tests\App\ActivityLogging\Infrastructure\Dbal;

use App\ActivityLogging\Infrastructure\Dbal\StoredNameDecoder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StoredNameDecoderTest extends TestCase
{
    #[DataProvider('provideStoredNames')]
    public function testItDecodesStoredNames(string $storedName, string $expectedName): void
    {
        self::assertSame($expectedName, (new StoredNameDecoder())->decode($storedName));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideStoredNames(): iterable
    {
        yield 'plain name' => ['srv1', 'srv1'];

        yield 'empty name' => ['', ''];

        yield 'ampersand entity' => ['R&amp;D', 'R&D'];

        yield 'double and single quote entities' => ['&quot;a&quot; &#039;b&#039;', '"a" \'b\''];

        yield 'UTF-8 entity' => ['caf&eacute;', 'café'];

        yield 'tags stay as text, no HTML escaping' => ['&lt;b&gt;', '<b>'];

        yield 'escaped quote' => ["it\\'s", "it's"];

        yield 'literal backslash written raw is stripped' => ['C:\\temp', 'C:temp'];

        yield 'slash marker' => ['srv1#S#cpu', 'srv1/cpu'];

        yield 'backslash marker' => ['C:#BS#temp', 'C:\\temp'];

        yield 'markers are decoded after the backslashes are stripped' => ['a\\#BS#b', 'a\\b'];

        yield 'entities are decoded before the markers' => ['a&#35;S&#35;b', 'a/b'];
    }
}
