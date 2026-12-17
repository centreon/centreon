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

namespace Tests\App\AiConfiguration\Infrastructure\Console;

use App\AiConfiguration\Infrastructure\Console\AiProviderTokensReport;
use App\AiConfiguration\Infrastructure\Console\AiProviderTokensReportPrinter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;

final class AiProviderTokensReportPrinterTest extends TestCase
{
    public function testAnErrorIsPrintedAsTextEvenWhenItHoldsFormatterTags(): void
    {
        $report = new AiProviderTokensReport();
        $report->failed('AI provider 3 "<info>Anthropic</>"', 'details are logged in /var/log/<error>web</>.log');

        $output = new BufferedOutput();

        $exitCode = AiProviderTokensReportPrinter::print(new SymfonyStyle(new ArrayInput([]), $output), $report);

        self::assertSame(Command::FAILURE, $exitCode);
        $display = $output->fetch();
        self::assertStringContainsString('ERROR  AI provider 3 "<info>Anthropic</>"', $display);
        self::assertStringContainsString('- Error: details are logged in /var/log/<error>web</>.log', $display);
    }
}
