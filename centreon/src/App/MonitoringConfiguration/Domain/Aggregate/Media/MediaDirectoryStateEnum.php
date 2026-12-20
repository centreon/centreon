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

namespace App\MonitoringConfiguration\Domain\Aggregate\Media;

/**
 * What the disk tells of a folder's directory, so that a directory that cannot be read is never taken for an
 * empty or missing one.
 */
enum MediaDirectoryStateEnum: string
{
    case Missing = 'missing';

    /** There, but its content cannot be listed or reached: nothing can be told of its files. */
    case Unreadable = 'unreadable';

    /**
     * A symbolic link to a directory: files are written through it, it is never renamed, deleting its folder removes
     * the link but never what it points to, and the synchronization keeps its images.
     */
    case Link = 'link';

    /**
     * A symbolic link that leads to no reachable directory (a disk not mounted, a missing target, a file, no
     * permission): nothing can be told of its files, and nothing can be written through it.
     */
    case BrokenLink = 'broken_link';

    case Readable = 'readable';
}
