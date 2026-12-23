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
use App\Security\Domain\Aggregate\ResourceAccess;
use App\Security\Domain\Aggregate\ResourceAccessTarget;
use App\Security\Domain\Aggregate\ResourceAccessTargetTypeEnum;
use App\Security\Domain\Exception\ResourceAccessLinkNotFoundException;
use App\Security\Domain\Repository\LinkedAccessGroupRepository;
use App\Security\Domain\Repository\ResourceAccessTargetRepository;

final readonly class ResourceAccessLinkGuard
{
    public function __construct(
        private LinkedAccessGroupRepository $accessGroupRepository,
        private ResourceAccessTargetRepository $targetRepository,
    ) {
    }

    /**
     * Checks the access groups and the targets of a resource access; only those it did not have before its change, if any.
     *
     * @throws ResourceAccessLinkNotFoundException
     */
    public function assertLinksExist(ResourceAccess $resourceAccess, ?ResourceAccess $previous = null): void
    {
        $groupIds = array_values(array_diff($resourceAccess->accessGroupIds, $previous->accessGroupIds ?? []));
        $foundIds = array_map(
            static fn (LinkedAccessGroup $group): int => $group->id,
            $this->accessGroupRepository->findByIds($groupIds)->toArray(),
        );
        $missingIds = array_values(array_diff($groupIds, $foundIds));
        if ($missingIds !== []) {
            throw ResourceAccessLinkNotFoundException::forAccessGroups($missingIds);
        }

        foreach (ResourceAccessTargetTypeEnum::cases() as $type) {
            $ids = array_values(array_diff($resourceAccess->targets->of($type), $previous?->targets->of($type) ?? []));
            if ($ids === []) {
                continue;
            }

            $foundIds = array_map(
                static fn (ResourceAccessTarget $target): int => $target->id,
                $this->targetRepository->findByIds($type, $ids)->toArray(),
            );
            $missingIds = array_values(array_diff($ids, $foundIds));
            if ($missingIds !== []) {
                throw ResourceAccessLinkNotFoundException::forTargets($type, $missingIds);
            }
        }
    }
}
