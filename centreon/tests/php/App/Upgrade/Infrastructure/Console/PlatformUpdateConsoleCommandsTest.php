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

namespace Tests\App\Upgrade\Infrastructure\Console;

use App\Upgrade\Application\Command\FinishPlatformUpdateCommand;
use App\Upgrade\Application\Command\UpdatePlatformToVersionCommand;
use App\Upgrade\Infrastructure\Console\FinishPlatformUpdateConsoleCommand;
use App\Upgrade\Infrastructure\Console\UpdatePlatformToVersionConsoleCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\App\Shared\Double\CommandBusSpy;

final class PlatformUpdateConsoleCommandsTest extends TestCase
{
    public function testUpdateToPrintsTheNextUpdate(): void
    {
        $commandBus = new CommandBusSpy();
        $commandBus->result = '24.10.2';

        $tester = $this->tester($commandBus, 'centreon:upgrade:update-to');

        self::assertSame(Command::SUCCESS, $tester->execute(['version' => '24.10.1']));
        self::assertEquals([new UpdatePlatformToVersionCommand('24.10.1')], $commandBus->executed);
        self::assertSame("next=24.10.2\n", $tester->getDisplay());
    }

    public function testUpdateToPrintsAnEmptyLineAfterTheLastUpdate(): void
    {
        $tester = $this->tester(new CommandBusSpy(), 'centreon:upgrade:update-to');

        self::assertSame(Command::SUCCESS, $tester->execute(['version' => '24.10.1']));
        self::assertSame("next=\n", $tester->getDisplay());
    }

    public function testFinishRunsTheFinishCommand(): void
    {
        $commandBus = new CommandBusSpy();
        $tester = $this->tester($commandBus, 'centreon:upgrade:finish');

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertEquals([new FinishPlatformUpdateCommand()], $commandBus->executed);
    }

    /**
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function provideCommands(): iterable
    {
        yield 'update-to' => ['centreon:upgrade:update-to', ['version' => '24.10.1']];

        yield 'finish' => ['centreon:upgrade:finish', []];
    }

    /**
     * @param array<string, string> $input
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('provideCommands')]
    public function testReportsTheFailure(string $name, array $input): void
    {
        $commandBus = new CommandBusSpy();
        $commandBus->exception = new \RuntimeException('Cannot execute query');

        $tester = $this->tester($commandBus, $name);

        self::assertSame(Command::FAILURE, $tester->execute($input));
        self::assertStringContainsString('[ERROR] Cannot execute query', $tester->getDisplay());
    }

    private function tester(CommandBusSpy $commandBus, string $name): CommandTester
    {
        $application = new Application();
        $application->addCommand(new UpdatePlatformToVersionConsoleCommand($commandBus));
        $application->addCommand(new FinishPlatformUpdateConsoleCommand($commandBus));

        return new CommandTester($application->find($name));
    }
}
