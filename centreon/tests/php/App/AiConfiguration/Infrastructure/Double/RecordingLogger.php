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

namespace Tests\App\AiConfiguration\Infrastructure\Double;

use Psr\Log\AbstractLogger;

/**
 * Keeps every record it is given, whatever the level, with the message's placeholders filled from its context
 * (the SQL statements a logging DBAL middleware reports are only there).
 */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<string> */
    public array $messages = [];

    /** @var list<array{level: string, context: array<array-key, mixed>}> */
    public array $records = [];

    public function log(mixed $level, string|\Stringable $message, array $context = []): void
    {
        if (! \is_string($level)) {
            throw new \LogicException(sprintf('Expected a PSR-3 string level, got "%s".', get_debug_type($level)));
        }
        $this->records[] = ['level' => $level, 'context' => $context];
        $this->messages[] = strtr((string) $message, array_map(
            static fn (mixed $value): string => \is_scalar($value) ? (string) $value : '',
            array_combine(array_map(static fn (string $key): string => '{' . $key . '}', array_keys($context)), $context),
        ));
    }
}
