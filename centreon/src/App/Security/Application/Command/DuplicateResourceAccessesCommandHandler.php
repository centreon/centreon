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

use App\Security\Domain\Aggregate\ResourceAccess;
use App\Security\Domain\Aggregate\ResourceAccessId;
use App\Security\Domain\Aggregate\ResourceAccessName;
use App\Security\Domain\Event\ResourceAccessCreated;
use App\Security\Domain\Repository\ResourceAccessConfigurationRepository;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Event\EventBus;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class DuplicateResourceAccessesCommandHandler
{
    public function __construct(
        private ResourceAccessConfigurationRepository $repository,
        private EventBus $eventBus,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Each copy is named after its original with the first free "_<n>" suffix, as legacy does.
     */
    public function __invoke(DuplicateResourceAccessesCommand $command): DuplicatedResourceAccesses
    {
        $requestedIds = [];
        foreach ($command->ids as $id) {
            $requestedIds[$id->value] = $id;
        }

        $originals = [];
        foreach ($this->repository->findByIds(new Collection(array_values($requestedIds), ResourceAccessId::class)) as $resourceAccess) {
            $originals[$resourceAccess->id()->value] = $resourceAccess;
        }

        $copies = [];
        $missingIds = [];
        $nameTooLongIds = [];
        foreach (array_keys($requestedIds) as $id) {
            $original = $originals[$id] ?? null;
            if (! $original instanceof ResourceAccess) {
                $missingIds[] = $id;

                continue;
            }

            $names = $this->findFreeNames($original->name, $command->copiesPerResourceAccess);
            if ($names === null) {
                $nameTooLongIds[] = $id;

                continue;
            }

            foreach ($names as $name) {
                $copy = $original->duplicate($name);
                $this->repository->addCopy($copy, $original->id());
                $this->repository->refreshMemberAccesses($copy->id());
                $this->eventBus->fire(ResourceAccessCreated::of($copy, $command->actor, $this->clock->now()));
                $copies[] = $copy;
            }
        }

        return new DuplicatedResourceAccesses(new Collection($copies, ResourceAccess::class), $missingIds, $nameTooLongIds);
    }

    /**
     * @return ?list<ResourceAccessName> null when a free name would exceed the maximum length
     */
    private function findFreeNames(ResourceAccessName $original, int $count): ?array
    {
        $names = [];
        for ($copyNumber = 1; count($names) < $count; $copyNumber++) {
            $candidate = ResourceAccessName::copyName($original, $copyNumber);
            if (mb_strlen($candidate) > ResourceAccessName::MAX_LENGTH) {
                return null;
            }

            $name = new ResourceAccessName($candidate);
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
