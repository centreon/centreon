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

namespace Tests\Www\Install;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InstallSqlFilesTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function filesImportedInATransaction(): iterable
    {
        foreach (['insertMacros.sql', 'insertCommands.sql', 'insertTimeperiods.sql', 'var/baseconf/centreon-engine.sql', 'var/baseconf/centreon-broker.sql', 'insertTopology.sql', 'insertBaseConf.sql', 'insertACL.sql'] as $file) {
            yield $file => [$file];
        }
    }

    #[DataProvider('filesImportedInATransaction')]
    public function testHoldsNoStatementCommittingTheTransaction(string $file): void
    {
        $path = __DIR__ . '/../../../../www/install/' . $file;
        if (! is_file($path)) {
            self::markTestSkipped('The install directory is removed once the platform is installed');
        }

        self::assertDoesNotMatchRegularExpression(
            '/^\s*(\/\*!\d+\s*)?(LOCK|UNLOCK|ALTER|CREATE|DROP|TRUNCATE|RENAME)\b|SET\s+(@@)?autocommit/im',
            (string) file_get_contents($path),
        );
    }
}
