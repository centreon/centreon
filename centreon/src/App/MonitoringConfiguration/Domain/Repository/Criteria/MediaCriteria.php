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

namespace App\MonitoringConfiguration\Domain\Repository\Criteria;

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\Shared\Domain\Repository\PaginableCriteria;
use App\Shared\Domain\Repository\PaginableCriteriaTrait;
use App\Shared\Domain\Repository\SortableCriteria;
use App\Shared\Domain\Repository\SortableCriteriaTrait;
use Webmozart\Assert\Assert;

final class MediaCriteria implements PaginableCriteria, SortableCriteria
{
    use PaginableCriteriaTrait;
    use SortableCriteriaTrait;
    use ActorScopedCriteriaTrait;

    private ?string $name = null;

    private ?string $search = null;

    private ?MediaDirectoryId $folderId = null;

    private bool $userFoldersOnly = false;

    private bool $imageManagement = false;

    public function withName(string $name): self
    {
        // notEmpty() relies on empty(), which would wrongly reject a legitimate name of "0"
        Assert::stringNotEmpty($name);

        $new = clone $this;
        $new->name = $name;

        return $new;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    /**
     * Matches the media whose file name or folder name contains the value.
     */
    public function withSearch(string $search): self
    {
        Assert::stringNotEmpty($search);

        $new = clone $this;
        $new->search = $search;

        return $new;
    }

    public function getSearch(): ?string
    {
        return $this->search;
    }

    public function withFolder(MediaDirectoryId $folderId): self
    {
        $new = clone $this;
        $new->folderId = $folderId;

        return $new;
    }

    public function getFolderId(): ?MediaDirectoryId
    {
        return $this->folderId;
    }

    /**
     * Leaves out the system folders, which the image folder access always lets a user read but the image
     * management does not list.
     */
    public function inUserFoldersOnly(): self
    {
        $new = clone $this;
        $new->userFoldersOnly = true;

        return $new;
    }

    public function isInUserFoldersOnly(): bool
    {
        return $this->userFoldersOnly;
    }

    /**
     * The media as the image management works on them: only those it can name on disk, a file name kept as stored
     * in a folder whose directory a folder may have now, with the directory legacy serves their files from. Without
     * it, every media linked to a folder, as the icon lookups and selectors always read them.
     */
    public function forImageManagement(): self
    {
        $new = clone $this;
        $new->imageManagement = true;

        return $new;
    }

    public function isForImageManagement(): bool
    {
        return $this->imageManagement;
    }

    /**
     * The sortable fields exposed by the API, mapped to the column of the listing query they sort on.
     *
     * @return array<string, string>
     */
    public function getFieldMapping(): array
    {
        return [
            'name' => 'img.img_path',
            'folder' => 'dir.dir_name',
        ];
    }
}
