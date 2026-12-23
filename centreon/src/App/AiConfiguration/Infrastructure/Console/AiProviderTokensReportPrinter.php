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

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Prints what moving the API tokens of the AI providers did, as the vault commands of Centreon do:
 * one block per provider, never a token. A provider that failed makes the command fail, after the
 * others were moved.
 */
final readonly class AiProviderTokensReportPrinter
{
    public static function print(SymfonyStyle $io, AiProviderTokensReport $report): int
    {
        if ($report->lines === []) {
            $io->writeln('No AI provider API token to move.');
        }

        foreach ($report->lines as $line) {
            $resource = OutputFormatter::escape($line->resource);
            if ($line->error !== null) {
                $error = OutputFormatter::escape($line->error);
                $io->writeln("<error>    ERROR  {$resource}</>");
                $io->writeln("<error>    - Error: {$error}</>");

                continue;
            }
            $io->writeln("<info>    OK  {$resource}</>");
            $io->writeln("<info>    - Tokens: {$line->tokens}</>");
        }

        return $report->hasFailures() ? Command::FAILURE : Command::SUCCESS;
    }
}
