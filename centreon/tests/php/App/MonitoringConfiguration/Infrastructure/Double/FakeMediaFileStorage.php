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
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryStateEnum;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaFileInfo;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaName;
use App\MonitoringConfiguration\Domain\Exception\MediaDirectoryOnDiskException;
use App\MonitoringConfiguration\Domain\Exception\MediaRootUnavailableException;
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

    /** Whether the media root can be read at all, as scan() needs. */
    public bool $rootAvailable = true;

    /** @var array<string, true> files that are symbolic links, by "directory/name": present, but never listed */
    public array $links = [];

    /** @var array<string, true> directories that are symbolic links: their files are present, but never listed */
    public array $linkedDirectories = [];

    /** @var array<string, true> files that cannot be read, by "directory/name" */
    public array $unreadable = [];

    /** @var array<string, true> directories there but which cannot be listed nor traversed: their files cannot be told */
    public array $unreadableDirectories = [];

    /** @var array<string, true> symbolic links whose target is gone, by "directory/name": not there, never listed */
    public array $danglingLinks = [];

    /** @var array<string, true> directories that are links whose target is gone, such as a disk not mounted */
    public array $danglingDirectoryLinks = [];

    /** @var list<string> files lying at the root of the media root, outside any folder: never listed */
    public array $rootFiles = [];

    public ?OperationJournal $journal = null;

    public function addFile(string $directory, string $name, string $content): void
    {
        $this->directories[$directory] = true;
        $this->files["{$directory}/{$name}"] = $content;
    }

    public function findFileInfo(MediaDirectory $directory, MediaName $name): ?MediaFileInfo
    {
        // as the real storage: a name holding a path names no file
        if (! $name->isPlainFileName() || ! $this->exists($directory, $name)) {
            return null;
        }

        $content = $this->files[$this->key($directory, $name)] ?? null;

        // a byte count, as filesize() gives
        return $content === null ? null : new MediaFileInfo(mb_strlen($content, '8bit'), new \DateTimeImmutable('@1700000000'));
    }

    public function inspectDirectory(MediaDirectory $directory): MediaDirectoryStateEnum
    {
        $this->journal?->recordRead("inspect:{$directory->value}");
        // as the real storage: a link, even dangling, tells nothing of the files behind it
        if (isset($this->linkedDirectories[$directory->value]) || isset($this->danglingDirectoryLinks[$directory->value])) {
            return MediaDirectoryStateEnum::Link;
        }

        if (isset($this->unreadableDirectories[$directory->value])) {
            return MediaDirectoryStateEnum::Unreadable;
        }

        return isset($this->directories[$directory->value]) ? MediaDirectoryStateEnum::Readable : MediaDirectoryStateEnum::Missing;
    }

    public function exists(MediaDirectory $directory, MediaName $name): bool
    {
        $this->journal?->recordRead("exists:{$directory->value}/{$name->value}");
        $key = $this->key($directory, $name);
        if (isset($this->unreadableDirectories[$directory->value]) || isset($this->danglingLinks[$key])) {
            return false;
        }

        return isset($this->files[$key]);
    }

    public function read(MediaDirectory $directory, MediaName $name): string
    {
        $this->failIfAsked(__FUNCTION__);
        if (isset($this->unreadable[$this->key($directory, $name)])) {
            throw new MediaStorageFailedException('The file cannot be read.');
        }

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
        if ($source === $target) {
            return;
        }

        // as the real storage: a missing source fails; a file or a directory of that name is in the way
        if (! isset($this->files[$source]) || isset($this->files[$target]) || isset($this->directories[$target])) {
            throw new MediaStorageFailedException('The target exists.');
        }

        $this->files[$target] = $this->files[$source];
        unset($this->files[$source]);
    }

    public function delete(MediaDirectory $directory, MediaName $name): void
    {
        // as the real storage: a name holding a path names no file to delete
        if (! $name->isPlainFileName()) {
            $this->calls[] = "delete-skipped:{$directory->value}/{$name->value}";

            return;
        }

        $this->record(__FUNCTION__, $this->key($directory, $name));
        $this->failIfAsked(__FUNCTION__);
        unset($this->files[$this->key($directory, $name)]);
    }

    public function createDirectory(MediaDirectory $directory): void
    {
        $this->record(__FUNCTION__, $directory->value);
        $this->failIfAsked(__FUNCTION__);
        // as file_exists(): a file at the root of that name is in the way too
        if (isset($this->directories[$directory->value]) || in_array($directory->value, $this->rootFiles, true)) {
            throw new MediaDirectoryOnDiskException($directory);
        }

        $this->directories[$directory->value] = true;
    }

    public function renameDirectory(MediaDirectory $source, MediaDirectory $target): void
    {
        $this->record(__FUNCTION__, "{$source->value}>{$target->value}");
        $this->failIfAsked(__FUNCTION__);
        if ($source->value === $target->value) {
            return;
        }

        if (isset($this->directories[$target->value]) || in_array($target->value, $this->rootFiles, true)) {
            throw new MediaDirectoryOnDiskException($target);
        }

        if (! isset($this->directories[$source->value])) {
            throw new MediaStorageFailedException('The directory is missing.');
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

    /**
     * Lists what the real storage lists: no hidden entry, no index page, no symbolic link, nothing at the root.
     */
    public function scan(): array
    {
        $this->journal?->recordRead('scan');
        if (! $this->rootAvailable) {
            throw MediaRootUnavailableException::unreadable();
        }

        $found = [];
        foreach (array_keys($this->directories) as $directory) {
            $directory = (string) $directory;
            if (! str_starts_with($directory, '.') && ! isset($this->linkedDirectories[$directory]) && ! isset($this->unreadableDirectories[$directory]) && ! isset($this->danglingDirectoryLinks[$directory])) {
                $found[$directory] = [];
            }
        }
        foreach (array_keys($this->files) as $key) {
            [$directory, $name] = explode('/', $key, 2);
            if (isset($found[$directory]) && ! str_starts_with($name, '.') && $name !== 'index.html' && ! isset($this->links[$key]) && ! isset($this->danglingLinks[$key])) {
                $found[$directory][] = $name;
            }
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
        // as the real storage: a stored name holding a path is refused by every file operation
        if (! $name->isPlainFileName()) {
            throw new MediaStorageFailedException(sprintf('The image name "%s" cannot name a file.', $name->value));
        }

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
