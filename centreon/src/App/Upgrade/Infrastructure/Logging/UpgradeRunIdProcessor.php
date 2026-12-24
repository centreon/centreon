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

namespace App\Upgrade\Infrastructure\Logging;

use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;

/**
 * Gives every upgrade log line the id of its run, which the processes it starts inherit through the environment.
 */
#[AsMonologProcessor(channel: 'upgrade')]
final readonly class UpgradeRunIdProcessor
{
    public const string ENV = 'CENTREON_UPGRADE_RUN_ID';

    public function __invoke(LogRecord $record): LogRecord
    {
        $extra = $record->extra;
        $extra['run_id'] = self::runId();

        return $record->with(extra: $extra);
    }

    public static function runId(): string
    {
        $runId = getenv(self::ENV);
        if (! is_string($runId) || $runId === '') {
            $runId = bin2hex(random_bytes(8));
            self::adopt($runId);
        }

        return $runId;
    }

    /**
     * Makes this process, and the ones it starts, log under the given run.
     */
    public static function adopt(string $runId): void
    {
        putenv(self::ENV . '=' . $runId);
        $_ENV[self::ENV] = $_SERVER[self::ENV] = $runId;
    }
}
