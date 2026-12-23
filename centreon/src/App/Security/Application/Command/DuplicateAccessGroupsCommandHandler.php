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

namespace App\Security\Application\Command;

use App\Security\Domain\Aggregate\AccessGroup;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessGroupName;
use App\Security\Domain\Event\AccessGroupCreated;
use App\Security\Domain\Repository\AccessGroupConfigurationRepository;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Event\EventBus;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class DuplicateAccessGroupsCommandHandler
{
    public function __construct(
        private AccessGroupConfigurationRepository $repository,
        private EventBus $eventBus,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Each copy is named after its original with the first free "_<n>" suffix, as legacy does.
     */
    public function __invoke(DuplicateAccessGroupsCommand $command): DuplicatedAccessGroups
    {
        $requestedIds = [];
        foreach ($command->ids as $id) {
            $requestedIds[$id->value] = $id;
        }

        $originals = [];
        foreach ($this->repository->findByIds(new Collection(array_values($requestedIds), AccessGroupId::class)) as $accessGroup) {
            $originals[$accessGroup->id()->value] = $accessGroup;
        }

        $copies = [];
        $missingIds = [];
        $nameTooLongIds = [];
        foreach (array_keys($requestedIds) as $id) {
            $original = $originals[$id] ?? null;
            if (! $original instanceof AccessGroup) {
                $missingIds[] = $id;

                continue;
            }

            $names = $this->findFreeNames($original->name, $command->copiesPerGroup);
            if ($names === null) {
                $nameTooLongIds[] = $id;

                continue;
            }

            foreach ($names as $name) {
                $copy = $original->duplicate($name);
                $this->repository->addCopy($copy, $original->id());
                $this->repository->refreshMemberSessions($copy->id());
                $this->eventBus->fire(AccessGroupCreated::of($copy, $command->actor, $this->clock->now()));
                $copies[] = $copy;
            }
        }

        return new DuplicatedAccessGroups(new Collection($copies, AccessGroup::class), $missingIds, $nameTooLongIds);
    }

    /**
     * @return ?list<AccessGroupName> null when a free name would not fit once stored
     */
    private function findFreeNames(AccessGroupName $original, int $count): ?array
    {
        $names = [];
        for ($copyNumber = 1; count($names) < $count; $copyNumber++) {
            $candidate = AccessGroupName::copyName($original, $copyNumber);
            if (mb_strlen($candidate) > AccessGroupName::MAX_LENGTH) {
                return null;
            }

            $name = new AccessGroupName($candidate);
            if (! $this->repository->canStoreName($name)) {
                return null;
            }
            if (! $this->repository->isNameUsed($name)) {
                $names[] = $name;
            }
        }

        return $names;
    }
}
