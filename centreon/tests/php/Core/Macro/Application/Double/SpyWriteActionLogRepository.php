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

namespace Tests\Core\Macro\Application\Double;

use Core\ActionLog\Application\Repository\WriteActionLogRepositoryInterface;
use Core\ActionLog\Domain\Model\ActionLog;

/**
 * Keeps the action logs written, with their details, in memory.
 */
final class SpyWriteActionLogRepository implements WriteActionLogRepositoryInterface
{
    /** @var list<ActionLog> */
    public array $actionLogs = [];

    /** @var array<int, array<string, string|int|bool>> details by action log id */
    public array $details = [];

    public function addAction(ActionLog $actionLog): int
    {
        $this->actionLogs[] = $actionLog;

        return count($this->actionLogs);
    }

    public function addActionDetails(ActionLog $actionLog, array $details): void
    {
        $this->details[(int) $actionLog->getId()] = $details;
    }
}
