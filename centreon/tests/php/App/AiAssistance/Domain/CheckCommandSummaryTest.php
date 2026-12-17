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

namespace Tests\App\AiAssistance\Domain;

use App\AiAssistance\Domain\CheckCommandSummary;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CheckCommandSummaryTest extends TestCase
{
    #[DataProvider('commandLines')]
    public function testSummary(string $commandLine, ?string $expected): void
    {
        self::assertSame($expected, CheckCommandSummary::fromCommandLine($commandLine));
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function commandLines(): iterable
    {
        yield 'centreon plugin' => [
            '/usr/lib/centreon/plugins/centreon_linux_snmp.pl --plugin=os::linux::snmp::plugin --hostname=10.0.0.1 '
            . "--snmp-community='s3cr3t' --mode=memory --warning-usage=80 --critical-usage=90",
            'centreon_linux_snmp.pl --plugin=os::linux::snmp::plugin --hostname --snmp-community --mode=memory '
            . '--warning-usage=80 --critical-usage=90',
        ];

        yield 'nagios plugin with short options' => [
            'check_http -H host -a user:pass -w 5 -c 10',
            'check_http -H -a -w 5 -c 10',
        ];

        yield 'option and value separated by a space' => [
            'check_x --mode memory --password hunter2 --extra',
            'check_x --mode=memory --password --extra',
        ];

        yield 'option glued to its value' => [
            'check_x --password=hunter2 --mode=cpu',
            'check_x --password --mode=cpu',
        ];

        yield 'short option with a glued value' => ['check_mysql -psecret -w 5', 'check_mysql -p -w 5'];

        yield 'quoted values with spaces' => [
            "check_x --description='a b c' --mode='my mode' --token \"x y\" --warning-x=\"1 2\"",
            "check_x --description --mode='my mode' --token --warning-x='1 2'",
        ];

        yield 'masked values' => [
            'check_x --password=*** --warning=*** --mode=***',
            'check_x --password --warning --mode',
        ];

        yield 'positional arguments are dropped' => ['check_x secret --mode=cpu other', 'check_x --mode=cpu'];

        yield 'only an executable' => ['/usr/bin/check_icmp', 'check_icmp'];

        yield 'empty string' => ['', null];

        yield 'whitespace only' => ["  \t ", null];
    }
}
