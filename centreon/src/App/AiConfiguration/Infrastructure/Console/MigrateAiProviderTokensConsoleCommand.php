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

/**
 * Run by bin/migrateCredentials.php, with the other vault:migrate-credentials:* commands.
 */
#[AsCommand(name: 'vault:migrate-credentials:ai-providers', description: 'Move the API tokens of the AI providers from the database to the vault')]
final readonly class MigrateAiProviderTokensConsoleCommand
{
    public function __construct(
        private AiProviderTokensMover $mover,
        private VaultInterface $vault,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        if (! $this->vault->isEnabled()) {
            $io->error('No vault is configured');

            return Command::FAILURE;
        }

        return AiProviderTokensReportPrinter::print($io, $this->mover->migrate());
    }
}
