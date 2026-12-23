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

use App\Security\Domain\Aggregate\AccessActionEnum;
use App\Security\Domain\Aggregate\ActionAccess;
use App\Security\Domain\Aggregate\LinkedAccessGroup;
use App\Security\Domain\Exception\ActionAccessLinkNotFoundException;
use App\Security\Domain\Repository\AccessActionRepository;
use App\Security\Domain\Repository\LinkedAccessGroupRepository;

final readonly class ActionAccessLinkGuard
{
    public function __construct(
        private LinkedAccessGroupRepository $accessGroupRepository,
        private AccessActionRepository $actionRepository,
    ) {
    }

    /**
     * Checks the access groups and the actions of an action access; only those it did not have before its change, if any.
     *
     * @throws ActionAccessLinkNotFoundException
     */
    public function assertLinksExist(ActionAccess $actionAccess, ?ActionAccess $previous = null): void
    {
        $groupIds = array_values(array_diff($actionAccess->accessGroupIds, $previous->accessGroupIds ?? []));
        $foundIds = array_map(
            static fn (LinkedAccessGroup $group): int => $group->id,
            $this->accessGroupRepository->findByIds($groupIds)->toArray(),
        );
        $missingIds = array_values(array_diff($groupIds, $foundIds));
        if ($missingIds !== []) {
            throw ActionAccessLinkNotFoundException::forAccessGroups($missingIds);
        }

        $available = $this->actionRepository->findAvailable();
        $unavailable = array_values(array_filter(
            $previous instanceof ActionAccess ? $actionAccess->actionsNotIn($previous) : $actionAccess->actions,
            static fn (AccessActionEnum $action): bool => ! in_array($action, $available, true),
        ));
        if ($unavailable !== []) {
            throw ActionAccessLinkNotFoundException::forActions($unavailable);
        }
    }
}
