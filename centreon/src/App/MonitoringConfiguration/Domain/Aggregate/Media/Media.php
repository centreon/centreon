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

use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\Shared\Domain\Aggregate\AggregateRoot;
use Webmozart\Assert\Assert;

/**
 * An image file stored in a folder. Renaming, moving or replacing the file keeps its id, so that the hosts,
 * services, groups, categories and dashboards referencing it keep their image.
 *
 * @extends AggregateRoot<MediaId>
 */
final class Media extends AggregateRoot
{
    /** What a TEXT column holds in a 3-byte charset. */
    public const COMMENT_MAX_LENGTH = 21_845;

    /** The largest file accepted, on every platform. */
    public const MAX_FILE_SIZE = 2_000_000;

    public ?string $comment;

    /** The name of its folder as shown, which legacy may have let differ from the directory. */
    public MediaDirectory $folderName;

    /**
     * @param MediaDirectory $directory the directory of its folder on disk, legacy's dir_alias, which builds its URL
     * @param ?MediaDirectory $folderName the name of its folder as shown, legacy's dir_name; the directory when null
     */
    public function __construct(
        ?MediaId $id,
        public MediaName $name,
        public MediaDirectory $directory,
        public MediaDirectoryId $directoryId,
        ?string $comment = null,
        ?MediaDirectory $folderName = null,
    ) {
        parent::__construct($id);
        $this->comment = $this->normalizeComment($comment);
        $this->folderName = $folderName ?? $directory;
    }

    public function rename(MediaName $name): void
    {
        $this->name = $name;
    }

    public function moveTo(MediaFolder $folder): void
    {
        $this->directoryId = $folder->id();
        $this->directory = $folder->directory;
        $this->folderName = $folder->name;
    }

    public function changeComment(?string $comment): void
    {
        $this->comment = $this->normalizeComment($comment);
    }

    public function isIn(MediaDirectoryId $directoryId): bool
    {
        return $this->directoryId->value === $directoryId->value;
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
