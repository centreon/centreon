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

namespace CentreonLegacy\Core\Migration;

use Adaptation\Log\LoggerUpgrade;
use App\Upgrade\Infrastructure\Console\MigrateConsoleCommand;
use CentreonLegacy\Core\Process\PhpConsole;
use Composer\InstalledVersions;
use Symfony\Component\Process\Exception\ProcessFailedException;

class MigrationLauncher
{
    /**
     * @param string|null $module null for the Centreon Web sets, which also records the platform version
     *
     * @throws \RuntimeException with the reason of the failure, extracted from the console output
     */
    public function migrate(?string $module = null): void
    {
        $command = ['bin/console.new', 'centreon:migrations:migrate', '--no-interaction'];
        if ($module !== null) {
            $command[] = '--module=' . $module;
        }

        // Logged before the console starts, so that it inherits the run of this line.
        LoggerUpgrade::create()->info(
            InstalledVersions::getRootPackage()['pretty_version'],
            $module === null ? 'Running the Centreon Web migrations' : sprintf('Running the migrations of the "%s" module', $module)
        );

        // A wide terminal keeps the rendered exception message on a single line.
        $env = ['COLUMNS' => '1000'];
        if ($module !== null) {
            $env[MigrateConsoleCommand::UPDATE_LOCK_HELD_ENV] = '1';
        }
        $process = PhpConsole::process($command, $env);
        $process->run();

        if (! $process->isSuccessful()) {
            // The whole output: the message keeps only the reason.
            LoggerUpgrade::create()->error(
                InstalledVersions::getRootPackage()['pretty_version'],
                $module === null ? 'The Centreon Web migrations failed' : sprintf('The migrations of the "%s" module failed', $module),
                new ProcessFailedException($process)
            );
            $reason = self::extractFailureReason($process->getErrorOutput() . $process->getOutput());

            throw new \RuntimeException($reason !== '' ? $reason : sprintf(
                'Exit code %s (%s): check "%s"',
                $process->getExitCode(),
                $process->getExitCodeText(),
                LoggerUpgrade::logFile()
            ));
        }

        $output = $process->getErrorOutput() . $process->getOutput();
        if (str_contains($output, '[WARNING]')) {
            LoggerUpgrade::create()->warning(
                InstalledVersions::getRootPackage()['pretty_version'],
                'The migrations passed with warnings: ' . $output
            );
        }
    }

    /**
     * The error the command reports, or the exception the console renders, without the lines around it.
     *
     * @return string empty when neither is found: the raw output is for the log, not the user
     */
    public static function extractFailureReason(string $output): string
    {
        $patterns = [
            '/^ ?\[ERROR\] (.+?)(?:\R[ \t]*\R|\s*\z)/ms',
            // Thrown before the command runs, e.g. on an invalid option.
            '/^\s*In \S+ line \d+:[ \t]*\R(?:[ \t]*\R)*(.+?)\R[ \t]*\R/ms',
        ];

        $reason = '';
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $output, $matches) === 1) {
                $reason = $matches[1];

                break;
            }
        }

        return trim((string) preg_replace('/\s+/', ' ', $reason));
    }
}
