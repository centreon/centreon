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

namespace App\MonitoringConfiguration\Domain\Aggregate\MediaFolder;

use App\MonitoringConfiguration\Domain\Aggregate\Media\Media;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;

use App\Shared\Domain\Aggregate\AggregateRoot;
use Webmozart\Assert\Assert;

/**
 * A folder of images, stored as a directory of the media root. Its directory is named after it, except for some
 * legacy folders whose name was changed without their directory (dir_name and dir_alias differ): legacy serves the
 * files from the directory, and so does this aggregate.
 *
 * @extends AggregateRoot<MediaDirectoryId>
 */
final class MediaFolder extends AggregateRoot
{
    public const COMMENT_MAX_LENGTH = Media::COMMENT_MAX_LENGTH;

    public ?string $comment;

    /** The directory of the media root holding its files, legacy's dir_alias. */
    public MediaDirectory $directory;

    /**
     * @param MediaDirectory $name the name shown, legacy's dir_name
     * @param ?MediaDirectory $directory the directory on disk; the name when null
     */
    public function __construct(
        ?MediaDirectoryId $id,
        public MediaDirectory $name,
        ?string $comment = null,
        ?MediaDirectory $directory = null,
    ) {
        parent::__construct($id);
        $this->comment = $this->normalizeComment($comment);
        $this->directory = $directory ?? $name;
    }

    /**
     * Renames the folder and its directory alike, which also brings a legacy folder back in line.
     */
    public function rename(MediaDirectory $name): void
    {
        $this->name = $name;
        $this->directory = $name;
    }

    public function changeComment(?string $comment): void
    {
        $this->comment = $this->normalizeComment($comment);
    }

    public function isSystem(): bool
    {
        if ($this->name->isSystem()) {
            return true;
        }

        return $this->directory->isSystem();
    }

    /**
     * A blank comment is no comment.
     */
    private function normalizeComment(?string $comment): ?string
    {
        if ($comment === null || trim($comment) === '') {
            return null;
        }

        Assert::maxLength($comment, self::COMMENT_MAX_LENGTH);

        return $comment;
    }
}
