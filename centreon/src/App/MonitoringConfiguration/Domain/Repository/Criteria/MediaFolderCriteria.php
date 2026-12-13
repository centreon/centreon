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

use App\Shared\Domain\Repository\PaginableCriteria;
use App\Shared\Domain\Repository\PaginableCriteriaTrait;
use Webmozart\Assert\Assert;

/**
 * Narrows a listing of image folders, sorted by name.
 */
final class MediaFolderCriteria implements PaginableCriteria
{
    use PaginableCriteriaTrait;
    use ActorScopedCriteriaTrait;

    private ?string $search = null;

    private bool $userFoldersOnly = false;

    /**
     * Matches the folders whose name contains the value.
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

    /**
     * Leaves out the system folders.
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
}
