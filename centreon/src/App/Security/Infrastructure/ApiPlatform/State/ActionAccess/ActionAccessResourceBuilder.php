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

namespace App\Security\Infrastructure\ApiPlatform\State\ActionAccess;

use App\Security\Domain\Aggregate\ActionAccess;
use App\Security\Domain\Aggregate\LinkedAccessGroup;
use App\Security\Domain\Repository\LinkedAccessGroupRepository;
use App\Security\Infrastructure\ApiPlatform\Resource\ActionAccess\ActionAccessListItemOutput;
use App\Security\Infrastructure\ApiPlatform\Resource\ActionAccess\ActionAccessResource;
use App\Security\Infrastructure\ApiPlatform\Resource\LinkedAccessGroup\LinkedAccessGroupOutput;
use App\Shared\Domain\Collection;

final readonly class ActionAccessResourceBuilder
{
    public function __construct(
        private LinkedAccessGroupRepository $accessGroupRepository,
    ) {
    }

    public function build(ActionAccess $actionAccess): ActionAccessResource
    {
        return new ActionAccessResource(
            id: $actionAccess->id()->value,
            name: $actionAccess->name->value,
            description: $actionAccess->description,
            activated: $actionAccess->isActivated,
            accessGroups: array_values(array_map(
                static fn (LinkedAccessGroup $group): LinkedAccessGroupOutput => new LinkedAccessGroupOutput($group->id, $group->name),
                $this->accessGroupRepository->findByIds($actionAccess->accessGroupIds)->toArray(),
            )),
            actions: $actionAccess->actions,
        );
    }

    /**
     * @param iterable<ActionAccess> $actionAccesses
     *
     * @return Collection<ActionAccessListItemOutput> in the order of the action accesses
     */
    public function buildList(iterable $actionAccesses): Collection
    {
        $items = [];
        foreach ($actionAccesses as $actionAccess) {
            $items[] = new ActionAccessListItemOutput(
                id: $actionAccess->id()->value,
                name: $actionAccess->name->value,
                description: $actionAccess->description,
                activated: $actionAccess->isActivated,
                accessGroupsCount: count($actionAccess->accessGroupIds),
            );
        }

        return new Collection($items, ActionAccessListItemOutput::class);
    }
}
