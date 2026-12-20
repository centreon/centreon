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

use CentreonDBStatement;

/**
 * A statement whose rows a callback gives, from the values bound to it, once executed.
 */
final class FakeStatement extends CentreonDBStatement
{
    /** @var array<int|string, mixed> */
    private array $bound = [];

    /** @var list<array<string, mixed>> */
    private array $rows = [];

    /**
     * @param \Closure(array<int|string, mixed>): list<array<string, mixed>> $run
     */
    public function __construct(private readonly \Closure $run)
    {
    }

    public function bindValue(int|string $param, mixed $value, int $type = \PDO::PARAM_STR): bool
    {
        $this->bound[$param] = $value;

        return true;
    }

    public function execute($parameters = null): bool
    {
        $this->rows = ($this->run)($this->bound);

        return true;
    }

    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return array_shift($this->rows) ?? false;
    }
}
