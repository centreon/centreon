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

namespace Tests\www\class\Double;

/**
 * In-memory statement returning the rows of one listModification() query.
 */
class FakeLogActionStatement
{
    /** @var list<array<string, mixed>> */
    private array $rows = [];

    private int $actionLogId = 0;

    /**
     * @param array<int, list<array{string, string}>> $logs
     */
    public function __construct(private readonly string $query, private readonly array $logs)
    {
    }

    public function bindValue(string $param, mixed $value, int $type = 0): bool
    {
        if ($param === ':action_log_id') {
            $this->actionLogId = (int) $value;
        }

        return true;
    }

    public function execute(): bool
    {
        if (str_contains($this->query, 'FROM log_action')) {
            foreach (array_keys($this->logs) as $logId) {
                $this->rows[] = ['action_log_id' => $logId, 'action_log_date' => $logId, 'action_type' => 'c'];
            }
        } elseif (str_contains($this->query, "field_name = 'refMacroPassword'")) {
            foreach ($this->logs[$this->actionLogId] as [$name, $value]) {
                if ($name === 'refMacroPassword') {
                    $this->rows[] = ['field_value' => $value];
                }
            }
        } else {
            foreach ($this->logs[$this->actionLogId] as [$name, $value]) {
                $this->rows[] = ['action_log_id' => $this->actionLogId, 'field_name' => $name, 'field_value' => $value];
            }
        }

        return true;
    }

    public function fetch(int $mode = 0): array|false
    {
        return array_shift($this->rows) ?? false;
    }
}
