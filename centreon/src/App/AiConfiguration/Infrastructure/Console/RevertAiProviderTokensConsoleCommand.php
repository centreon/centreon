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

namespace App\AiConfiguration\Infrastructure\Console;

use App\Shared\Domain\VaultInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Run by bin/revertCredentials.php, with the other vault:revert-credentials:* commands.
 */
#[AsCommand(name: 'vault:revert-credentials:ai-providers', description: 'Move the API tokens of the AI providers from the vault back to the database')]
final readonly class RevertAiProviderTokensConsoleCommand
{
    public function __construct(
        private AiProviderTokensMover $mover,
        private VaultInterface $vault,
        #[Autowire('%kernel.logs_dir%/%kernel.environment%.web.log')]
        private string $logFile,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        if (! $this->vault->isEnabled()) {
            $io->error('No vault is configured');

            return Command::FAILURE;
        }

        $report = $this->mover->revert();
        $exitCode = AiProviderTokensReportPrinter::print($io, $report);
        if ($report->hasMoves()) {
            $io->writeln(sprintf('If a vault entry could not be removed, it is logged as an error in %s.', $this->logFile));
        }

        return $exitCode;
    }
}
