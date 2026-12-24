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

namespace App\PlatformStatus\Infrastructure\File;

use Symfony\Component\Lock\LockFactory;

/**
 * Reads what a broker writes to its named pipe each time somebody opens it.
 */
class PipeReader
{
    /** The broker looks for a reader ten times a second, then gathers its statistics. */
    private const SECONDS_TO_START = 2;
    private const SECONDS_BETWEEN_CHUNKS = 10;
    private const CHUNK_BYTES = 65536;

    public function __construct(
        private readonly LockFactory $lockFactory,
    ) {
    }

    /**
     * @return string|null null when nobody writes
     */
    public function read(string $path): ?string
    {
        // two readers of a pipe would each get a part of the content
        $lock = $this->lockFactory->createLock('broker-statistics-' . hash('xxh128', $path), ttl: 60);
        $deadline = microtime(true) + self::SECONDS_TO_START;
        while (! $lock->acquire()) {
            if (microtime(true) > $deadline) {
                return null;
            }
            usleep(50_000);
        }

        try {
            return $this->readPipe($path);
        } finally {
            $lock->release();
        }
    }

    /**
     * Once the broker started to write, the pipe is read to its end: closing it halfway makes the broker stop
     * publishing its statistics until it restarts.
     */
    private function readPipe(string $path): ?string
    {
        // "n" does not wait for a writer to open the pipe
        $pipe = fopen($path, 'rn');
        if ($pipe === false) {
            return null;
        }

        $content = '';
        $timeout = self::SECONDS_TO_START;
        while ($this->waitForData($pipe, $timeout)) {
            // from now on, an empty read means the end of the content
            stream_set_blocking($pipe, true);
            $timeout = self::SECONDS_BETWEEN_CHUNKS;
            $chunk = fread($pipe, self::CHUNK_BYTES);
            if ($chunk === false || $chunk === '') {
                break;
            }
            $content .= $chunk;
        }
        fclose($pipe);

        return $content === '' ? null : $content;
    }

    /**
     * @param resource $pipe
     */
    private function waitForData($pipe, int $seconds): bool
    {
        $read = [$pipe];
        $write = null;
        $except = null;

        return stream_select($read, $write, $except, $seconds) === 1;
    }
}
