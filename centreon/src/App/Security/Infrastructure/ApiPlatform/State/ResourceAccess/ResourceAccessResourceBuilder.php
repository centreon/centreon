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

namespace App\Security\Infrastructure\ApiPlatform\State\ResourceAccess;

use App\Security\Domain\Aggregate\LinkedAccessGroup;
use App\Security\Domain\Aggregate\ResourceAccess;
use App\Security\Domain\Aggregate\ResourceAccessTarget;
use App\Security\Domain\Aggregate\ResourceAccessTargetTypeEnum;
use App\Security\Domain\Repository\LinkedAccessGroupRepository;
use App\Security\Domain\Repository\ResourceAccessTargetRepository;
use App\Security\Infrastructure\ApiPlatform\Resource\LinkedAccessGroup\LinkedAccessGroupOutput;
use App\Security\Infrastructure\ApiPlatform\Resource\ResourceAccess\ResourceAccessListItemOutput;
use App\Security\Infrastructure\ApiPlatform\Resource\ResourceAccess\ResourceAccessResource;
use App\Security\Infrastructure\ApiPlatform\Resource\ResourceAccess\ResourceAccessTargetOutput;
use App\Shared\Domain\Collection;

final readonly class ResourceAccessResourceBuilder
{
    public function __construct(
        private LinkedAccessGroupRepository $accessGroupRepository,
        private ResourceAccessTargetRepository $targetRepository,
    ) {
    }

    public function build(ResourceAccess $resourceAccess): ResourceAccessResource
    {
        return new ResourceAccessResource(
            id: $resourceAccess->id()->value,
            name: $resourceAccess->name->value,
            description: $resourceAccess->description,
            comment: $resourceAccess->comment,
            activated: $resourceAccess->isActivated,
            accessGroups: array_values(array_map(
                static fn (LinkedAccessGroup $group): LinkedAccessGroupOutput => new LinkedAccessGroupOutput($group->id, $group->name),
                $this->accessGroupRepository->findByIds($resourceAccess->accessGroupIds)->toArray(),
            )),
            allHosts: $resourceAccess->targets->includesAll(ResourceAccessTargetTypeEnum::Host),
            hosts: $this->buildTargets($resourceAccess, ResourceAccessTargetTypeEnum::Host),
            allHostGroups: $resourceAccess->targets->includesAll(ResourceAccessTargetTypeEnum::HostGroup),
            hostGroups: $this->buildTargets($resourceAccess, ResourceAccessTargetTypeEnum::HostGroup),
            excludedHosts: $this->buildTargets($resourceAccess, ResourceAccessTargetTypeEnum::ExcludedHost),
            allServiceGroups: $resourceAccess->targets->includesAll(ResourceAccessTargetTypeEnum::ServiceGroup),
            serviceGroups: $this->buildTargets($resourceAccess, ResourceAccessTargetTypeEnum::ServiceGroup),
            metaServices: $this->buildTargets($resourceAccess, ResourceAccessTargetTypeEnum::MetaService),
            allImageFolders: $resourceAccess->targets->includesAll(ResourceAccessTargetTypeEnum::ImageFolder),
            imageFolders: $this->buildTargets($resourceAccess, ResourceAccessTargetTypeEnum::ImageFolder),
            pollers: $this->buildTargets($resourceAccess, ResourceAccessTargetTypeEnum::Poller),
            hostCategories: $this->buildTargets($resourceAccess, ResourceAccessTargetTypeEnum::HostCategory),
            serviceCategories: $this->buildTargets($resourceAccess, ResourceAccessTargetTypeEnum::ServiceCategory),
        );
    }

    /**
     * @param iterable<ResourceAccess> $resourceAccesses
     *
     * @return Collection<ResourceAccessListItemOutput> in the order of the resource accesses
     */
    public function buildList(iterable $resourceAccesses): Collection
    {
        $items = [];
        foreach ($resourceAccesses as $resourceAccess) {
            $items[] = new ResourceAccessListItemOutput(
                id: $resourceAccess->id()->value,
                name: $resourceAccess->name->value,
                description: $resourceAccess->description,
                activated: $resourceAccess->isActivated,
                accessGroupsCount: count($resourceAccess->accessGroupIds),
                includesAll: $resourceAccess->targets->wholeTypes(),
            );
        }

        return new Collection($items, ResourceAccessListItemOutput::class);
    }

    /**
     * @return list<ResourceAccessTargetOutput>
     */
    private function buildTargets(ResourceAccess $resourceAccess, ResourceAccessTargetTypeEnum $type): array
    {
        return array_values(array_map(
            static fn (ResourceAccessTarget $target): ResourceAccessTargetOutput => new ResourceAccessTargetOutput($target->id, $target->name),
            $this->targetRepository->findByIds($type, $resourceAccess->targets->of($type))->toArray(),
        ));
    }
}
