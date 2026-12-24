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

namespace Tests\www\include\common;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// The legacy helpers live outside the Composer classmap.
require_once __DIR__ . '/../../../../../www/include/common/common-Func.php';

final class ChangeRequestedTest extends TestCase
{
    /**
     * @param array<string, mixed> $post
     */
    #[DataProvider('provideChanges')]
    public function testRequestThatChangesSomething(?string $action, array $post): void
    {
        self::assertTrue(is_change_requested($action, $post));
    }

    /**
     * @return iterable<string, array{string|null, array<string, mixed>}>
     */
    public static function provideChanges(): iterable
    {
        foreach (['a', 'c', 'cs', 'd', 'm', 's', 'u', 'ms', 'mu', 'mc', 'e', 'dp', 'dv', 'mvH', 'as', 'ss', 'us', 'ds', 'ah', 'dh', 'li', 'sync', 'un', 'mun'] as $action) {
            yield "action {$action}" => [$action, []];
        }

        yield 'action of the list above the table' => [null, ['o' => '42', 'o1' => 'd', 'o2' => '']];

        yield 'action of the list below the table' => [null, ['o' => '42', 'o1' => '', 'o2' => 'd']];

        yield 'submitted action, another one in the address' => ['w', ['o' => 'd']];

        yield 'new object saved' => ['w', ['submitA' => 'Save']];

        yield 'object saved' => ['w', ['submitC' => 'Save']];

        yield 'folder of images moved' => ['w', ['submitM' => 'Apply']];

        yield 'object saved, with the button sent as a file' => ['w', ['submitC' => ['name' => 'button.txt']]];

        yield 'several objects saved' => [null, ['submitMC' => 'Save']];
    }

    /**
     * @param array<string, mixed> $post
     */
    #[DataProvider('provideReads')]
    public function testRequestThatOnlyReads(?string $action, array $post): void
    {
        self::assertFalse(is_change_requested($action, $post));
    }

    /**
     * @return iterable<string, array{string|null, array<string, mixed>}>
     */
    public static function provideReads(): iterable
    {
        yield 'list' => [null, []];

        yield 'object viewed' => ['w', []];

        yield 'time ranges of a time period' => ['v', []];

        yield 'metrics of a meta service' => ['ci', []];

        yield 'metric viewed' => ['ws', []];

        yield 'notifications of a contact' => ['dn', ['o' => 'dn', 'contact' => '1']];

        yield 'monitoring view' => ['svcOV', []];

        yield 'search in a list' => [null, ['o' => '42', 'o1' => '', 'o2' => '', 'searchCG' => 'ops', 'Search' => 'Search']];
    }
}
