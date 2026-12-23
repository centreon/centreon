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

namespace App\Security\Infrastructure\ApiPlatform\State\MenuAccess;

use App\Security\Domain\Aggregate\LinkedAccessGroup;
use App\Security\Domain\Aggregate\MenuAccess;
use App\Security\Domain\Repository\LinkedAccessGroupRepository;
use App\Security\Infrastructure\ApiPlatform\Resource\LinkedAccessGroup\LinkedAccessGroupOutput;
use App\Security\Infrastructure\ApiPlatform\Resource\MenuAccess\MenuAccessListItemOutput;
use App\Security\Infrastructure\ApiPlatform\Resource\MenuAccess\MenuAccessResource;
use App\Security\Infrastructure\ApiPlatform\Resource\MenuAccess\MenuPageRightOutput;
use App\Shared\Domain\Collection;

final readonly class MenuAccessResourceBuilder
{
    public function __construct(
        private LinkedAccessGroupRepository $accessGroupRepository,
    ) {
    }

    public function build(MenuAccess $menuAccess): MenuAccessResource
    {
        $pages = [];
        foreach ($menuAccess->pageRights->byPageId as $pageId => $right) {
            $pages[] = new MenuPageRightOutput($pageId, $right);
        }

        return new MenuAccessResource(
            id: $menuAccess->id()->value,
            name: $menuAccess->name->value,
            alias: $menuAccess->alias,
            comment: $menuAccess->comment,
            activated: $menuAccess->isActivated,
            accessGroups: array_values(array_map(
                static fn (LinkedAccessGroup $group): LinkedAccessGroupOutput => new LinkedAccessGroupOutput($group->id, $group->name),
                $this->accessGroupRepository->findByIds($menuAccess->accessGroupIds)->toArray(),
            )),
            pages: $pages,
        );
    }

    /**
     * @param iterable<MenuAccess> $menuAccesses
     *
     * @return Collection<MenuAccessListItemOutput> in the order of the menu accesses
     */
    public function buildList(iterable $menuAccesses): Collection
    {
        $items = [];
        foreach ($menuAccesses as $menuAccess) {
            $items[] = new MenuAccessListItemOutput(
                id: $menuAccess->id()->value,
                name: $menuAccess->name->value,
                alias: $menuAccess->alias,
                activated: $menuAccess->isActivated,
                accessGroupsCount: count($menuAccess->accessGroupIds),
            );
        }

        return new Collection($items, MenuAccessListItemOutput::class);
    }
}
