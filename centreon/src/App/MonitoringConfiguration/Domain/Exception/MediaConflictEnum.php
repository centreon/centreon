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

namespace App\MonitoringConfiguration\Domain\Exception;

/**
 * The code each refusal of the image management carries, so that a client tells them apart without reading the
 * message: the API answers it as "code" next to the message. Stable values: never renumber one.
 */
enum MediaConflictEnum: int
{
    /** The folder already holds an image of that name. */
    case ImageNameTaken = 40901;

    /** A folder of that name exists, or a legacy one that cannot be shown. */
    case FolderNameTaken = 40902;

    /** The image is stored under a name holding a path: it can only be commented or deleted. */
    case ImageUnmovable = 40903;

    /** Another folder keeps its files in the same directory. */
    case SharedDirectory = 40904;

    /** The file of the image is missing from disk: a synchronization forgets it. */
    case FileMissing = 40905;

    /** The directory of the folder is missing from disk, cannot be read, or is a link: the message tells which. */
    case DirectoryMissing = 40906;

    /**
     * A directory of that name is on disk without a folder: a synchronization registers it. Answered as a 422
     * field error, whose body carries no code: kept for the logs only.
     */
    case DirectoryOnDisk = 40907;

    /** The name is kept for a folder shipped with Centreon. Answered as a 422 field error, like 40907. */
    case ReservedFolderName = 40908;

    /** Another write moved the image while this one was starting: reloading and trying again is enough. */
    case ImageMovedMeanwhile = 40909;

    /** Legacy linked the image to several folders: it cannot be renamed, nor moved into one of them. */
    case ImageSharedByFolders = 40910;
}
