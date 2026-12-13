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

namespace App\MonitoringConfiguration\Domain\Service;

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryStateEnum;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaFileInfo;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaName;
use App\MonitoringConfiguration\Domain\Exception\MediaDirectoryOnDiskException;
use App\MonitoringConfiguration\Domain\Exception\MediaRootUnavailableException;
use App\MonitoringConfiguration\Domain\Exception\MediaStorageFailedException;

/**
 * The media root: one directory per image folder, holding the image files. A write is atomic: a reader sees
 * the former content or the new one, never a partial file.
 */
interface MediaFileStorageInterface
{
    /**
     * The size and modification time of the file, null when it is missing, cannot be reached, or when the stored
     * name holds a path and so names no file of the folder.
     */
    public function findFileInfo(MediaDirectory $directory, MediaName $name): ?MediaFileInfo;

    /**
     * Whether the directory of a folder is there, whether its files can be listed and reached, and whether it is a
     * symbolic link, dangling or not, checked first: it may stand for a disk not mounted yet.
     */
    public function inspectDirectory(MediaDirectory $directory): MediaDirectoryStateEnum;

    /**
     * Whether the file is there, a symbolic link to a file included, as legacy's file_exists() told.
     *
     * @throws MediaStorageFailedException when the stored name is not a plain file name
     */
    public function exists(MediaDirectory $directory, MediaName $name): bool;

    /**
     * @throws MediaStorageFailedException when the file is missing or unreadable
     */
    public function read(MediaDirectory $directory, MediaName $name): string;

    /**
     * Writes the file, replacing its content when it exists. The directory is created when missing.
     *
     * @throws MediaStorageFailedException
     */
    public function write(MediaDirectory $directory, MediaName $name, string $content): void;

    /**
     * Moves or renames the file.
     *
     * @throws MediaStorageFailedException when the source is missing, the target exists or the move fails
     */
    public function move(MediaDirectory $sourceDirectory, MediaName $sourceName, MediaDirectory $targetDirectory, MediaName $targetName): void;

    /**
     * Deletes the file; a missing file is already deleted, and a stored name holding a path names no file to delete.
     *
     * @throws MediaStorageFailedException
     */
    public function delete(MediaDirectory $directory, MediaName $name): void;

    /**
     * Creates the directory of a new folder, with an empty index page so that the web server lists nothing.
     *
     * @throws MediaDirectoryOnDiskException when a directory of that name exists: a synchronization registers it
     * @throws MediaStorageFailedException
     */
    public function createDirectory(MediaDirectory $directory): void;

    /**
     * Renames the directory of a folder.
     *
     * @throws MediaDirectoryOnDiskException when a directory of the new name exists
     * @throws MediaStorageFailedException when the directory is missing or the rename fails
     */
    public function renameDirectory(MediaDirectory $source, MediaDirectory $target): void;

    /**
     * Deletes the directory of a folder with its files; a missing directory is already deleted.
     *
     * @throws MediaStorageFailedException
     */
    public function deleteDirectory(MediaDirectory $directory): void;

    /**
     * The image candidates found in the media root: every directory and the regular files it holds, by
     * name, as they are on disk. Hidden entries and the placeholder index page are left out.
     *
     * Symbolic links are not listed: a file is registered only when it really is in its folder.
     *
     * A directory that cannot be read is left out: {@see inspectDirectory()} tells it apart from a missing one.
     *
     * @throws MediaRootUnavailableException when the media root is missing, not a directory or cannot be listed or traversed
     *
     * @return array<string, list<string>> file names by directory name
     */
    public function scan(): array;

    /**
     * The free space of the file system holding the media root, null when it cannot be told.
     */
    public function findFreeSpace(): ?int;
}
