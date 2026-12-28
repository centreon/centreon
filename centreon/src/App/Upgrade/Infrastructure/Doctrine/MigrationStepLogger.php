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

namespace App\Upgrade\Infrastructure\Doctrine;

use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\Event\MigrationsVersionEventArgs;
use Doctrine\Migrations\Version\Direction;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

/**
 * Adds the upgrade step keys to Doctrine log lines, logs each migration completed once Doctrine committed it,
 * and keeps the skip reasons and the warnings of the migrations.
 */
final class MigrationStepLogger extends AbstractLogger
{
    private const array FAILURE_LEVELS = [LogLevel::ERROR, LogLevel::CRITICAL, LogLevel::ALERT, LogLevel::EMERGENCY];

    /** @var array<string, string> by migration version */
    private array $skipReasons = [];

    /** @var list<string> */
    private array $warnings = [];

    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly string $platformVersion,
        private readonly string $step,
    ) {
    }

    /**
     * @param array<array-key, mixed> $context
     */
    public function log(mixed $level, string|\Stringable $message, array $context = []): void
    {
        // Interpolated here: the "version" placeholder of Doctrine names the migration, not the platform version.
        $replacements = [];
        foreach ($context as $key => $value) {
            if (is_scalar($value) || $value instanceof \Stringable) {
                $replacements['{' . $key . '}'] = (string) $value;
            }
        }

        // Doctrine gives the reason of a skip to its log line only.
        $skippedVersion = $context['version'] ?? null;
        $reason = $context['reason'] ?? null;
        $skipped = is_string($skippedVersion) && is_string($reason);
        if ($skipped) {
            $this->skipReasons[$skippedVersion] = $reason;
        }

        // AbstractMigration::warnIf() names its migration in the context.
        $migration = $context['migration'] ?? null;
        if ($level === LogLevel::WARNING && $migration instanceof AbstractMigration) {
            $this->warnings[] = sprintf('%s: %s', $migration::class, (string) $message);
        }

        if (array_key_exists('version', $context)) {
            $context['migration_version'] = $context['version'];
            unset($context['version']);
        }
        if ($migration instanceof AbstractMigration) {
            $context['migration_version'] ??= $migration::class;
            unset($context['migration']);
        }

        // Doctrine times a migration in "time", a query and a whole run in "duration", both in milliseconds.
        foreach (['time', 'duration'] as $durationKey) {
            if (is_int($context[$durationKey] ?? null) || is_float($context[$durationKey] ?? null)) {
                $context['duration_ms'] = (int) round($context[$durationKey]);
                unset($context[$durationKey]);
            }
        }

        $status = $skipped || in_array($level, self::FAILURE_LEVELS, true) ? 'failure' : 'running';

        $this->logger->log($level, strtr((string) $message, $replacements), [
            ...$context,
            'event' => 'upgrade.migration',
            'status' => $status,
            'version' => $this->platformVersion,
            'step' => $this->step,
        ]);
    }

    /**
     * Doctrine dispatches it once it has recorded the version and committed the migration's transaction, and only then.
     */
    public function onMigrationsVersionExecuted(MigrationsVersionEventArgs $event): void
    {
        $plan = $event->getPlan();
        $version = (string) $plan->getVersion();
        $direction = $plan->getDirection() === Direction::UP ? 'migrated' : 'reverted';
        $this->logger->info(sprintf('Migration %s %s: committed', $version, $direction), [
            'migration_version' => $version,
            'direction' => $direction,
            'duration_ms' => (int) round(($plan->getResult()?->getTime() ?? 0.0) * 1000),
            'event' => 'upgrade.migration',
            'status' => 'completed',
            'version' => $this->platformVersion,
            'step' => $this->step,
        ]);
    }

    public function skipReason(string $version): ?string
    {
        return $this->skipReasons[$version] ?? null;
    }

    /**
     * @return list<string> what the migrations warned of, with their class
     */
    public function warnings(): array
    {
        return $this->warnings;
    }
}
