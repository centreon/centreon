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

use App\Security\Domain\Aggregate\ActionAccess;
use App\Security\Domain\Aggregate\ActionAccessId;
use App\Security\Domain\Aggregate\ActionAccessName;
use App\Security\Domain\Event\ActionAccessCreated;
use App\Security\Domain\Repository\ActionAccessRepository;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Event\EventBus;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class DuplicateActionAccessesCommandHandler
{
    public function __construct(
        private ActionAccessRepository $repository,
        private EventBus $eventBus,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Each copy is named after its original with the first free "_<n>" suffix, as legacy does.
     */
    public function __invoke(DuplicateActionAccessesCommand $command): DuplicatedActionAccesses
    {
        $requestedIds = [];
        foreach ($command->ids as $id) {
            $requestedIds[$id->value] = $id;
        }

        $originals = [];
        foreach ($this->repository->findByIds(new Collection(array_values($requestedIds), ActionAccessId::class)) as $actionAccess) {
            $originals[$actionAccess->id()->value] = $actionAccess;
        }

        $copies = [];
        $missingIds = [];
        $nameTooLongIds = [];
        foreach (array_keys($requestedIds) as $id) {
            $original = $originals[$id] ?? null;
            if (! $original instanceof ActionAccess) {
                $missingIds[] = $id;

                continue;
            }

            $names = $this->findFreeNames($original->name, $command->copiesPerActionAccess);
            if ($names === null) {
                $nameTooLongIds[] = $id;

                continue;
            }

            foreach ($names as $name) {
                $copy = $original->duplicate($name);
                $this->repository->addCopy($copy, $original->id());
                $this->repository->refreshMemberSessions($copy->id());
                $this->eventBus->fire(ActionAccessCreated::of($copy, $command->actor, $this->clock->now()));
                $copies[] = $copy;
            }
        }

        return new DuplicatedActionAccesses(new Collection($copies, ActionAccess::class), $missingIds, $nameTooLongIds);
    }

    /**
     * @return ?list<ActionAccessName> null when a free name would exceed the maximum length
     */
    private function findFreeNames(ActionAccessName $original, int $count): ?array
    {
        $names = [];
        for ($copyNumber = 1; count($names) < $count; $copyNumber++) {
            $candidate = ActionAccessName::copyName($original, $copyNumber);
            if (mb_strlen($candidate) > ActionAccessName::MAX_LENGTH) {
                return null;
            }

            $name = new ActionAccessName($candidate);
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
