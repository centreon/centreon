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

namespace App\MonitoringConfiguration\Application\Command;

use App\MonitoringConfiguration\Application\Service\ResourceAccessRuleGuard;
use App\MonitoringConfiguration\Application\Service\ServiceGroupRelationsUpdater;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroup;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupAlias;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupName;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupDisabled;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupEnabled;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupUpdated;
use App\MonitoringConfiguration\Domain\Exception\ServiceGroupAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\ServiceGroupNotFoundException;
use App\MonitoringConfiguration\Domain\Repository\ServiceGroupRepository;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Repository\ResourceAccessRepository;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Event\EventBus;
use App\Shared\Domain\NoValue;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommandHandler]
final readonly class PatchServiceGroupCommandHandler
{
    public function __construct(
        private ServiceGroupRepository $repository,
        private ServiceGroupRelationsUpdater $relations,
        private ResourceAccessRuleGuard $ruleGuard,
        private ResourceAccessRepository $resourceAccessRepository,
        private EventBus $eventBus,
        private ClockInterface $clock,
        #[Autowire(env: 'bool:default::IS_CLOUD_PLATFORM')]
        private bool $isCloudPlatform = false,
    ) {
    }

    /**
     * A change of the status alone enables or disables the group, and only when the status differs from the stored
     * one; any other change updates it, even to the same values. A command changing nothing writes and fires nothing.
     */
    public function __invoke(PatchServiceGroupCommand $command): void
    {
        $serviceGroup = $this->repository->findOne($command->id, $command->actor);
        if (! $serviceGroup instanceof ServiceGroup) {
            throw new ServiceGroupNotFoundException([$command->id->value]);
        }

        // References first: a restricted actor must not tell a taken name from a reference out of their scope.
        $services = $command->serviceIds instanceof ListChange
            ? $this->relations->services($serviceGroup, $command->serviceIds, $command->actor)
            : null;
        $serviceTemplates = $command->serviceTemplates instanceof ListChange
            ? $this->relations->serviceTemplates($serviceGroup, $command->serviceTemplates)
            : null;
        $ruleIds = $this->isCloudPlatform && $command->resourceAccessRuleIds instanceof ListChange
            ? $this->giveableRuleIds($serviceGroup, $command->resourceAccessRuleIds, $command)
            : null;

        if ($command->name instanceof ServiceGroupName && $this->repository->isNameUsedByAnotherGroup($command->name, $serviceGroup->id())) {
            throw ServiceGroupAlreadyExistsException::forName($command->name->value);
        }

        $changesOtherThanStatus = ! $command->name instanceof NoValue
            || ! $command->alias instanceof NoValue
            || ! $command->geoCoordinates instanceof NoValue
            || ! $command->comment instanceof NoValue
            || $services instanceof Collection
            || $serviceTemplates instanceof Collection
            || $ruleIds instanceof Collection;

        if (! $changesOtherThanStatus) {
            if (is_bool($command->activated) && $command->activated !== $serviceGroup->isActivated) {
                $this->changeStatus($serviceGroup, $command->activated, $command);
            }

            return;
        }

        $previousPollerIds = $this->repository->findPollerIdsToFlag($serviceGroup->id());

        if ($command->name instanceof ServiceGroupName) {
            $serviceGroup->rename($command->name);
        }
        if ($command->alias instanceof ServiceGroupAlias) {
            $serviceGroup->changeAlias($command->alias);
        }
        if (! $command->geoCoordinates instanceof NoValue) {
            $serviceGroup->changeGeoCoordinates($command->geoCoordinates);
        }
        if (! $command->comment instanceof NoValue) {
            $serviceGroup->changeComment($command->comment);
        }
        if ($command->activated === true) {
            $serviceGroup->enable();
        } elseif ($command->activated === false) {
            $serviceGroup->disable();
        }
        if ($services instanceof Collection) {
            $serviceGroup->replaceServices($services);
        }
        if ($serviceTemplates instanceof Collection) {
            $serviceGroup->replaceServiceTemplates($serviceTemplates);
        }
        $this->repository->update($serviceGroup);

        $pollerIds = $this->repository->findPollerIdsToFlag($serviceGroup->id());
        if ($command->activated === false) {
            $pollerIds = $this->union($pollerIds, $this->repository->findPollerIdsToFlagIncludingDisabled($serviceGroup->id()));
        }

        $this->eventBus->fire(ServiceGroupUpdated::of(
            $serviceGroup,
            $this->loggedRuleIds($serviceGroup, $ruleIds),
            $ruleIds instanceof Collection,
            $previousPollerIds,
            $pollerIds,
            $command->actor,
            $this->clock->now(),
        ));
    }

    /**
     * The rules the group ends with, once every rule sent, whatever the change, is one the actor may give.
     *
     * @param ListChange<AccessGroupId> $change
     *
     * @return Collection<AccessGroupId>
     */
    private function giveableRuleIds(ServiceGroup $serviceGroup, ListChange $change, PatchServiceGroupCommand $command): Collection
    {
        $this->ruleGuard->assertGiveable(
            new Collection($change->values, AccessGroupId::class),
            $command->actor,
            $command->mayGiveEveryResourceAccessRule,
            match ($change->mode) {
                ListChangeModeEnum::Replace => 'resourceAccessRuleIds',
                ListChangeModeEnum::Add => 'resourceAccessRuleIdsToAdd',
                ListChangeModeEnum::Remove => 'resourceAccessRuleIdsToRemove',
            },
        );

        return $this->relations->resourceAccessRuleIds($serviceGroup->id(), $change, $command->actor, $command->mayGiveEveryResourceAccessRule);
    }

    private function changeStatus(ServiceGroup $serviceGroup, bool $activated, PatchServiceGroupCommand $command): void
    {
        if ($activated) {
            $serviceGroup->enable();
            $this->repository->update($serviceGroup);
            $this->eventBus->fire(new ServiceGroupEnabled(
                $serviceGroup->id(),
                $serviceGroup->name,
                $this->repository->findPollerIdsToFlag($serviceGroup->id()),
                $command->actor,
                $this->clock->now(),
            ));

            return;
        }

        $serviceGroup->disable();
        $this->repository->update($serviceGroup);
        $this->eventBus->fire(new ServiceGroupDisabled(
            $serviceGroup->id(),
            $serviceGroup->name,
            $this->repository->findPollerIdsToFlagIncludingDisabled($serviceGroup->id()),
            $command->actor,
            $this->clock->now(),
        ));
    }

    /**
     * @param ?Collection<AccessGroupId> $ruleIds
     *
     * @return Collection<AccessGroupId>
     */
    private function loggedRuleIds(ServiceGroup $serviceGroup, ?Collection $ruleIds): Collection
    {
        if (! $this->isCloudPlatform) {
            return new Collection([], AccessGroupId::class);
        }

        return $ruleIds ?? $this->resourceAccessRepository->findRuleIdsByServiceGroup($serviceGroup->id());
    }

    /**
     * @param Collection<PollerId> $pollerIds
     * @param Collection<PollerId> $otherPollerIds
     *
     * @return Collection<PollerId>
     */
    private function union(Collection $pollerIds, Collection $otherPollerIds): Collection
    {
        $union = [];
        foreach ([...$pollerIds->toArray(), ...$otherPollerIds->toArray()] as $pollerId) {
            $union[$pollerId->value] ??= $pollerId;
        }

        return new Collection(array_values($union), PollerId::class);
    }
}
