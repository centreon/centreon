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

namespace Tests\App\Shared\Double;

use App\Shared\Application\Command\CommandBus;

/**
 * Records what was dispatched, and can be told to fail so a caller's error handling is exercised.
 */
final class CommandBusSpy implements CommandBus
{
    /** @var list<object> */
    public array $executed = [];

    public bool $throws = false;

    public ?\Throwable $exception = null;

    public mixed $result = null;

    /** @var (\Closure(object): bool)|null fails only the commands it accepts */
    public ?\Closure $failsFor = null;

    /** @var (\Closure(object): ?\Throwable)|null the exception to throw for the commands it names */
    public ?\Closure $throwsFor = null;

    public function execute(object $command): mixed
    {
        $this->executed[] = $command;

        $specific = $this->throwsFor instanceof \Closure ? ($this->throwsFor)($command) : null;
        if ($specific instanceof \Throwable) {
            throw $specific;
        }

        if ($this->exception instanceof \Throwable) {
            throw $this->exception;
        }

        if ($this->throws || ($this->failsFor instanceof \Closure && ($this->failsFor)($command))) {
            throw new \RuntimeException('The command failed.');
        }

        return $this->result;
    }
}
