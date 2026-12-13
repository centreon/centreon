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

namespace App\Monitoring\Application\Command;

use App\Monitoring\Domain\Exception\InvalidDowntimeWindowException;
use App\Monitoring\Domain\Exception\MonitoredGroupNotFoundException;
use App\Monitoring\Domain\Exception\MonitoredResourceNotFoundException;
use App\Monitoring\Domain\Exception\TooManyDowntimeTargetsException;
use App\Monitoring\Domain\Model\Comment\CommentText;
use App\Monitoring\Domain\Model\Downtime\DowntimeWindow;
use App\Monitoring\Domain\Model\Resource\MonitoredGroupTypeEnum;
use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Monitoring\Domain\Repository\MonitoredResourceRepository;
use App\Monitoring\Domain\Service\EngineCommandSenderInterface;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Collection;
use Psr\Clock\ClockInterface;
use Webmozart\Assert\Assert;

#[AsCommandHandler]
final readonly class ScheduleDowntimesCommandHandler
{
    /** The most hosts and services one request may schedule a downtime on, once its groups are expanded. */
    public const MAX_TARGETS = 10_000;

    public function __construct(
        private MonitoredResourceRepository $resourceRepository,
        private EngineCommandSenderInterface $engineCommandSender,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws InvalidDowntimeWindowException
     * @throws MonitoredResourceNotFoundException
     * @throws MonitoredGroupNotFoundException
     * @throws TooManyDowntimeTargetsException
     */
    public function __invoke(ScheduleDowntimesCommand $command): void
    {
        Assert::true(
            $command->resources !== [] || $command->hostGroupIds !== [] || $command->serviceGroupIds !== [] || $command->pollerIds !== [],
            'A downtime needs at least one target.',
        );
        $comment = new CommentText($command->comment);
        $now = $this->clock->now();
        $window = $command->fixed
            ? DowntimeWindow::fixed($command->startTime, $command->endTime, $now)
            : DowntimeWindow::flexible($command->startTime, $command->endTime, $command->duration, $now);

        $groups = array_filter([
            MonitoredGroupTypeEnum::HostGroup->value => $command->hostGroupIds,
            MonitoredGroupTypeEnum::ServiceGroup->value => $command->serviceGroupIds,
            MonitoredGroupTypeEnum::Poller->value => $command->pollerIds,
        ]);

        // All or nothing: a target that brings nothing fails the whole request, before any member of a group is loaded.
        $targets = [];
        foreach ($this->resolveResources($command) as $resource) {
            $targets[$this->key($resource)] = $resource;
        }

        foreach ($groups as $type => $ids) {
            $type = MonitoredGroupTypeEnum::from($type);
            $ids = array_values(array_unique($ids));
            if (array_diff($ids, $this->resourceRepository->findGroupsWithMembers($type, $ids, $command->actor)) !== []) {
                throw new MonitoredGroupNotFoundException($type);
            }
        }

        // A resource reached several ways is scheduled once. No lookup loads more than the maximum and one: that one
        // is enough to refuse the request. Groups emptied since they were checked bring nothing: the request fails
        // rather than answering that a downtime was scheduled on nothing.
        foreach ($groups as $type => $ids) {
            $type = MonitoredGroupTypeEnum::from($type);
            $members = $this->resourceRepository->findGroupMembers($type, array_values(array_unique($ids)), $command->actor, self::MAX_TARGETS + 1);
            if (count($members) === 0) {
                throw new MonitoredGroupNotFoundException($type);
            }

            $this->add($targets, $members);
        }

        // A host's services are given one by one rather than through a command covering them all: only those the
        // actor may see are reached.
        $hostIds = [];
        foreach ($targets as $target) {
            if ($command->withServices && $target->isHost()) {
                $hostIds[] = new HostId($target->id->hostId);
            }
        }

        if ($hostIds !== []) {
            $this->add($targets, $this->resourceRepository->findServicesOfHosts(
                new Collection($hostIds, HostId::class),
                $command->actor,
                self::MAX_TARGETS + 1,
            ));
        }

        $this->engineCommandSender->scheduleDowntimes(
            new Collection(array_values($targets), MonitoredResource::class),
            $window,
            $command->author,
            $comment,
        );
    }

    /**
     * @return Collection<MonitoredResource>
     */
    private function resolveResources(ScheduleDowntimesCommand $command): Collection
    {
        if ($command->resources === []) {
            return new Collection([], MonitoredResource::class);
        }

        $ids = [];
        foreach ($command->resources as $id) {
            $ids[$id->hostId . ':' . $id->serviceId] = $id;
        }

        $resources = $this->resourceRepository->findAccessible(
            new Collection(array_values($ids), MonitoredResourceId::class),
            $command->actor,
        );

        // All or nothing: scheduling only some of the resources would leave the user unsure of what was done.
        if (count($resources) !== count($ids)) {
            throw new MonitoredResourceNotFoundException();
        }

        return $resources;
    }

    /**
     * @param array<string, MonitoredResource> $targets
     * @param Collection<MonitoredResource> $resources
     *
     * @param-out array<string, MonitoredResource> $targets
     *
     * @throws TooManyDowntimeTargetsException
     */
    private function add(array &$targets, Collection $resources): void
    {
        foreach ($resources as $resource) {
            $targets[$this->key($resource)] ??= $resource;
        }

        if (count($targets) > self::MAX_TARGETS) {
            throw new TooManyDowntimeTargetsException(self::MAX_TARGETS);
        }
    }

    private function key(MonitoredResource $resource): string
    {
        return $resource->id->hostId . ':' . $resource->id->serviceId;
    }
}
