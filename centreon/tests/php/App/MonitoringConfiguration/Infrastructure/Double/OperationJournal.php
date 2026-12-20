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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Double;

/**
 * The writes several fakes perform, in the order they happened, so that a test can tell the database was
 * written before the disk.
 */
final class OperationJournal
{
    /** @var list<string> */
    public array $entries = [];

    /**
     * Whether the locks and the reads are journaled too, the reads as "read:…": off by default, so that the tests
     * of the writes only see the writes; on for the tests of the order of locks, reads and writes.
     */
    public bool $withLocksAndReads = false;

    public function record(string $entry): void
    {
        $this->entries[] = $entry;
    }

    public function recordRead(string $entry): void
    {
        if ($this->withLocksAndReads) {
            $this->entries[] = "read:{$entry}";
        }
    }

    public function recordLock(string $entry): void
    {
        if ($this->withLocksAndReads) {
            $this->entries[] = $entry;
        }
    }
}
