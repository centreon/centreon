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

namespace Tests\App\MonitoringConfiguration\Infrastructure;

use Symfony\Component\Filesystem\Filesystem;

/**
 * A media root of its own per test, in the system temporary directory, never the real www/img/media.
 */
trait TemporaryMediaRoot
{
    private ?string $mediaRoot = null;

    private function createMediaRoot(): string
    {
        $this->mediaRoot = sys_get_temp_dir() . '/centreon-media-' . bin2hex(random_bytes(6));
        mkdir($this->mediaRoot, 0o775, true);

        return $this->mediaRoot;
    }

    private function removeMediaRoot(): void
    {
        if ($this->mediaRoot !== null) {
            (new Filesystem())->remove($this->mediaRoot);
            $this->mediaRoot = null;
        }
    }

    private function writeMediaFile(string $directory, string $filename, string $content): string
    {
        $path = $this->mediaPath($directory, $filename);
        if (! is_dir(\dirname((string) $path))) {
            mkdir(\dirname((string) $path), 0o775, true);
        }
        file_put_contents($path, $content);

        return $path;
    }

    private function mediaPath(string $directory, string $filename = ''): string
    {
        if ($this->mediaRoot === null) {
            throw new \LogicException('createMediaRoot() first.');
        }

        return rtrim($this->mediaRoot . '/' . $directory . '/' . $filename, '/');
    }

    /**
     * @return list<string> every entry of the media root, relative to it, hidden ones included
     */
    private function mediaRootEntries(): array
    {
        if ($this->mediaRoot === null || ! is_dir($this->mediaRoot)) {
            return [];
        }

        $entries = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->mediaRoot, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );
        foreach ($iterator as $entry) {
            \assert($entry instanceof \SplFileInfo);
            $entries[] = mb_substr($entry->getPathname(), mb_strlen($this->mediaRoot) + 1);
        }
        sort($entries);

        return $entries;
    }
}
