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

namespace Tests\www\api\class;

use CentreonKeepalive;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../../../www/api/class/centreon_keepalive.class.php';

final class CentreonKeepaliveTest extends TestCase
{
    public function testItReadsThePageTheReactAppSends(): void
    {
        self::assertSame(50120, CentreonKeepalive::readCurrentPage(['page' => '50120']));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideNoPage(): iterable
    {
        yield 'no page, as from a legacy page' => [[]];

        yield 'zero' => [['page' => '0']];

        yield 'negative' => [['page' => '-504']];

        yield 'not a number' => [['page' => 'abc']];

        yield 'beyond the column' => [['page' => '2147483648']];

        yield 'a list' => [['page' => ['504']]];
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('provideNoPage')]
    public function testItKeepsThePageLastRecordedWithoutAValidPage(array $arguments): void
    {
        self::assertNull(CentreonKeepalive::readCurrentPage($arguments));
    }
}
