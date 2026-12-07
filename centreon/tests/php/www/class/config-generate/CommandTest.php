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

namespace Tests\www\class\ConfigGenerate;

use AbstractObject;
use Command;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

class CommandTest extends TestCase
{
    private const COMMAND_ID = 7;

    /**
     * @return iterable<string, array{int|null, string}>
     */
    public static function provideMultiLineCommands(): iterable
    {
        yield 'without shell' => [
            null,
            '$CENTREONPLUGINS$/plugin --mode=cpu --warning=80 --critical=90',
        ];

        yield 'with shell' => [
            1,
            "/bin/sh -c '\$CENTREONPLUGINS\$/plugin --mode=cpu --warning=80 --critical=90'",
        ];
    }

    #[DataProvider('provideMultiLineCommands')]
    public function testMultiLineCommandLineIsWrittenOnOneLineWithSpaces(
        ?int $enableShell,
        string $expectedCommandLine,
    ): void {
        // The constructor boots the kernel and the backend, which writing a cached command does not need.
        $command = (new ReflectionClass(Command::class))->newInstanceWithoutConstructor();
        $file = fopen('php://memory', 'w+');
        (new ReflectionProperty(AbstractObject::class, 'fp'))->setValue($command, $file);
        (new ReflectionProperty(Command::class, 'mail_bin'))->setValue($command, '/bin/mail');
        (new ReflectionProperty(Command::class, 'commands'))->setValue($command, [
            self::COMMAND_ID => [
                'command_id' => self::COMMAND_ID,
                'command_name' => 'check_cpu',
                'command_line_base' => "\$CENTREONPLUGINS\$/plugin --mode=cpu\r\n--warning=80\r\n--critical=90",
                'connector' => null,
                'enable_shell' => $enableShell,
            ],
        ]);

        $command->generateFromCommandId(self::COMMAND_ID);

        rewind($file);
        $this->assertSame(
            "\ndefine command {\n"
            . sprintf("    %-30s %s \n", 'command_name', 'check_cpu')
            . sprintf("    %-30s %s \n", 'command_line', $expectedCommandLine)
            . "}\n",
            stream_get_contents($file)
        );
    }
}
