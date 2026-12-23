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

namespace App\Security\Infrastructure\ApiPlatform\State\AccessGroup;

use App\Security\Domain\Aggregate\AccessGroup;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessGroupLinkTarget;
use App\Security\Domain\Aggregate\AccessGroupLinkTypeEnum;
use App\Security\Domain\Repository\AccessGroupConfigurationRepository;
use App\Security\Domain\Security\AccessGroupPermissionEnum;
use App\Security\Infrastructure\ApiPlatform\Resource\AccessGroup\AccessGroupContactOutput;
use App\Security\Infrastructure\ApiPlatform\Resource\AccessGroup\AccessGroupLinkOutput;
use App\Security\Infrastructure\ApiPlatform\Resource\AccessGroup\AccessGroupListItemOutput;
use App\Security\Infrastructure\ApiPlatform\Resource\AccessGroup\AccessGroupResource;
use App\Shared\Domain\Collection;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class AccessGroupResourceBuilder
{
    public function __construct(
        private AccessGroupConfigurationRepository $repository,
        private AuthorizationCheckerInterface $authorizationChecker,
    ) {
    }

    public function build(AccessGroup $accessGroup): AccessGroupResource
    {
        $id = $accessGroup->id();
        $canWrite = $this->authorizationChecker->isGranted(AccessGroupPermissionEnum::CanReadAndWrite->value);

        return new AccessGroupResource(
            id: $id->value,
            name: $accessGroup->name->value,
            alias: $accessGroup->alias,
            activated: $accessGroup->isActivated,
            contacts: array_map(
                static fn (AccessGroupLinkTarget $contact): AccessGroupContactOutput => new AccessGroupContactOutput(
                    $contact->id,
                    $contact->name,
                    $canWrite ? $contact->isAdministrator : null,
                ),
                $this->findTargets($accessGroup, AccessGroupLinkTypeEnum::Contact),
            ),
            contactGroups: $this->buildLinks($accessGroup, AccessGroupLinkTypeEnum::ContactGroup),
            menuAccesses: $this->buildLinks($accessGroup, AccessGroupLinkTypeEnum::MenuAccess),
            actionAccesses: $this->buildLinks($accessGroup, AccessGroupLinkTypeEnum::ActionAccess),
            resourceAccesses: $this->buildLinks($accessGroup, AccessGroupLinkTypeEnum::ResourceAccess),
            identityProviderRulesCount: $this->repository->countIdentityProviderRules(new Collection([$id], AccessGroupId::class))[$id->value] ?? 0,
        );
    }

    /**
     * @param iterable<AccessGroup> $accessGroups
     *
     * @return Collection<AccessGroupListItemOutput> in the order of the groups
     */
    public function buildList(iterable $accessGroups): Collection
    {
        $groups = [];
        foreach ($accessGroups as $accessGroup) {
            $groups[] = $accessGroup;
        }

        if ($groups === []) {
            return new Collection([], AccessGroupListItemOutput::class);
        }

        $ruleCounts = $this->repository->countIdentityProviderRules(new Collection(
            array_map(static fn (AccessGroup $group): AccessGroupId => $group->id(), $groups),
            AccessGroupId::class,
        ));

        return new Collection(
            array_map(
                static fn (AccessGroup $group): AccessGroupListItemOutput => new AccessGroupListItemOutput(
                    id: $group->id()->value,
                    name: $group->name->value,
                    alias: $group->alias,
                    activated: $group->isActivated,
                    contactsCount: count($group->links->of(AccessGroupLinkTypeEnum::Contact)),
                    contactGroupsCount: count($group->links->of(AccessGroupLinkTypeEnum::ContactGroup)),
                    menuAccessesCount: count($group->links->of(AccessGroupLinkTypeEnum::MenuAccess)),
                    actionAccessesCount: count($group->links->of(AccessGroupLinkTypeEnum::ActionAccess)),
                    resourceAccessesCount: count($group->links->of(AccessGroupLinkTypeEnum::ResourceAccess)),
                    identityProviderRulesCount: $ruleCounts[$group->id()->value] ?? 0,
                ),
                $groups,
            ),
            AccessGroupListItemOutput::class,
        );
    }

    /**
     * @return list<AccessGroupLinkOutput>
     */
    private function buildLinks(AccessGroup $accessGroup, AccessGroupLinkTypeEnum $type): array
    {
        return array_map(
            static fn (AccessGroupLinkTarget $target): AccessGroupLinkOutput => new AccessGroupLinkOutput($target->id, $target->name),
            $this->findTargets($accessGroup, $type),
        );
    }

    /**
     * @return list<AccessGroupLinkTarget>
     */
    private function findTargets(AccessGroup $accessGroup, AccessGroupLinkTypeEnum $type): array
    {
        return array_values($this->repository->findLinkTargets($type, $accessGroup->links->of($type))->toArray());
    }
}
