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

namespace App\Security\Application\Service;

use App\Security\Domain\Aggregate\LinkedAccessGroup;
use App\Security\Domain\Aggregate\MenuAccess;
use App\Security\Domain\Exception\MenuAccessLinkNotFoundException;
use App\Security\Domain\Repository\LinkedAccessGroupRepository;
use App\Security\Domain\Repository\MenuPageRepository;

final readonly class MenuAccessLinkGuard
{
    public function __construct(
        private LinkedAccessGroupRepository $accessGroupRepository,
        private MenuPageRepository $pageRepository,
    ) {
    }

    /**
     * Checks the access groups and the pages of a menu access; only those it did not have before its change, if any.
     *
     * @throws MenuAccessLinkNotFoundException
     */
    public function assertLinksExist(MenuAccess $menuAccess, ?MenuAccess $previous = null): void
    {
        $groupIds = array_values(array_diff($menuAccess->accessGroupIds, $previous->accessGroupIds ?? []));
        $foundIds = array_map(
            static fn (LinkedAccessGroup $group): int => $group->id,
            $this->accessGroupRepository->findByIds($groupIds)->toArray(),
        );
        $missingIds = array_values(array_diff($groupIds, $foundIds));
        if ($missingIds !== []) {
            throw MenuAccessLinkNotFoundException::forAccessGroups($missingIds);
        }

        $pageIds = array_values(array_diff($menuAccess->pageRights->pageIds(), $previous?->pageRights->pageIds() ?? []));
        $missingIds = array_values(array_diff($pageIds, $this->pageRepository->findExistingIds($pageIds)));
        if ($missingIds !== []) {
            throw MenuAccessLinkNotFoundException::forPages($missingIds);
        }
    }
}
