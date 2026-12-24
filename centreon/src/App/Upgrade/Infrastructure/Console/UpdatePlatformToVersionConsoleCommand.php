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

namespace App\Upgrade\Infrastructure\Console;

use App\Shared\Application\Command\CommandBus;
use App\Upgrade\Application\Command\UpdatePlatformToVersionCommand;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * For the upgrade wizard: prints "next=" followed by the next update, empty after the last one.
 */
#[AsCommand(name: 'centreon:upgrade:update-to', description: 'Run the legacy upgrade scripts of the next version', hidden: true)]
final readonly class UpdatePlatformToVersionConsoleCommand
{
    public const string NEXT_PREFIX = 'next=';

    public function __construct(
        private CommandBus $commandBus,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'The next update of the platform')]
        string $version,
    ): int {
        try {
            /** @var string|null $next */
            $next = $this->commandBus->execute(new UpdatePlatformToVersionCommand($version));
        } catch (\Throwable $exception) {
            $io->error($exception->getMessage());
            if ($io->isVerbose()) {
                $io->writeln((string) $exception);
            }

            return Command::FAILURE;
        }

        $io->writeln(self::NEXT_PREFIX . ($next ?? ''));

        return Command::SUCCESS;
    }
}
