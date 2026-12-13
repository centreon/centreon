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

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaFileInfo;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaName;
use App\MonitoringConfiguration\Domain\Exception\MediaFolderAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\MediaStorageFailedException;
use App\MonitoringConfiguration\Domain\Service\MediaFileStorageInterface;

/**
 * An in-memory media root. A file is keyed "directory/name"; {@see $failures} makes a method throw.
 */
final class FakeMediaFileStorage implements MediaFileStorageInterface
{
    /** @var array<string, string> file contents by "directory/name" */
    public array $files = [];

    /** @var array<string, true> the directories, by name */
    public array $directories = [];

    /** @var array<string, \Throwable> the exception a method throws, by method name */
    public array $failures = [];

    /** @var list<string> the writing calls, e.g. "write:logos/a.png" */
    public array $calls = [];

    public ?int $freeSpace = 1_000_000;

    public ?OperationJournal $journal = null;

    public function addFile(string $directory, string $name, string $content): void
    {
        $this->directories[$directory] = true;
        $this->files["{$directory}/{$name}"] = $content;
    }

    public function findFileInfo(MediaDirectory $directory, MediaName $name): ?MediaFileInfo
    {
        $content = $this->files[$this->key($directory, $name)] ?? null;

        return $content === null ? null : new MediaFileInfo(mb_strlen($content), new \DateTimeImmutable('@1700000000'));
    }

    public function exists(MediaDirectory $directory, MediaName $name): bool
    {
        return isset($this->files[$this->key($directory, $name)]);
    }

    public function read(MediaDirectory $directory, MediaName $name): string
    {
        $this->failIfAsked(__FUNCTION__);

        return $this->files[$this->key($directory, $name)]
            ?? throw new MediaStorageFailedException('The file cannot be read.');
    }

    public function write(MediaDirectory $directory, MediaName $name, string $content): void
    {
        $this->record(__FUNCTION__, $this->key($directory, $name));
        $this->failIfAsked(__FUNCTION__);
        $this->directories[$directory->value] = true;
        $this->files[$this->key($directory, $name)] = $content;
    }

    public function move(MediaDirectory $sourceDirectory, MediaName $sourceName, MediaDirectory $targetDirectory, MediaName $targetName): void
    {
        $source = $this->key($sourceDirectory, $sourceName);
        $target = $this->key($targetDirectory, $targetName);
        $this->record(__FUNCTION__, "{$source}>{$target}");
        $this->failIfAsked(__FUNCTION__);
        if ($source === $target || ! isset($this->files[$source])) {
            return;
        }

        if (isset($this->files[$target])) {
            throw new MediaStorageFailedException('The target exists.');
        }

        $this->files[$target] = $this->files[$source];
        unset($this->files[$source]);
    }

    public function delete(MediaDirectory $directory, MediaName $name): void
    {
        $this->record(__FUNCTION__, $this->key($directory, $name));
        $this->failIfAsked(__FUNCTION__);
        unset($this->files[$this->key($directory, $name)]);
    }

    public function createDirectory(MediaDirectory $directory): void
    {
        $this->record(__FUNCTION__, $directory->value);
        $this->failIfAsked(__FUNCTION__);
        if (isset($this->directories[$directory->value])) {
            throw new MediaFolderAlreadyExistsException($directory);
        }

        $this->directories[$directory->value] = true;
    }

    public function renameDirectory(MediaDirectory $source, MediaDirectory $target): void
    {
        $this->record(__FUNCTION__, "{$source->value}>{$target->value}");
        $this->failIfAsked(__FUNCTION__);
        if (isset($this->directories[$target->value])) {
            throw new MediaFolderAlreadyExistsException($target);
        }

        unset($this->directories[$source->value]);
        $this->directories[$target->value] = true;
        foreach ($this->files as $key => $content) {
            if (str_starts_with($key, $source->value . '/')) {
                unset($this->files[$key]);
                $this->files[$target->value . mb_substr($key, mb_strlen($source->value))] = $content;
            }
        }
    }

    public function deleteDirectory(MediaDirectory $directory): void
    {
        $this->record(__FUNCTION__, $directory->value);
        $this->failIfAsked(__FUNCTION__);
        unset($this->directories[$directory->value]);
        foreach (array_keys($this->files) as $key) {
            if (str_starts_with($key, $directory->value . '/')) {
                unset($this->files[$key]);
            }
        }
    }

    public function scan(): array
    {
        $found = [];
        foreach (array_keys($this->directories) as $directory) {
            $found[(string) $directory] = [];
        }
        foreach (array_keys($this->files) as $key) {
            [$directory, $name] = explode('/', $key, 2);
            $found[$directory][] = $name;
        }
        foreach ($found as &$names) {
            sort($names);
        }
        unset($names);
        ksort($found);

        return $found;
    }

    public function findFreeSpace(): ?int
    {
        return $this->freeSpace;
    }

    private function key(MediaDirectory $directory, MediaName $name): string
    {
        return $directory->value . '/' . $name->value;
    }

    private function record(string $method, string $target): void
    {
        $this->calls[] = "{$method}:{$target}";
        $this->journal?->record("disk:{$method}:{$target}");
    }

    private function failIfAsked(string $method): void
    {
        if (isset($this->failures[$method])) {
            throw $this->failures[$method];
        }
    }
}
