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

namespace Tests\App\MonitoringConfiguration\Application\Command;

use App\MonitoringConfiguration\Application\Command\DeleteServiceGroupCommand;
use App\MonitoringConfiguration\Application\Command\DeleteServiceGroupCommandHandler;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroup;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupName;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupDeleted;
use App\MonitoringConfiguration\Domain\Exception\ServiceGroupNotFoundException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceGroupRepository;
use Tests\App\Security\Infrastructure\Double\FakeDatasetRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;
use Tests\App\Shared\Double\EventBusSpy;

final class DeleteServiceGroupCommandHandlerTest extends TestCase
{
    private FakeServiceGroupRepository $repository;

    private EventBusSpy $eventBus;

    private FakeDatasetRepository $datasets;

    protected function setUp(): void
    {
        $this->repository = new FakeServiceGroupRepository();
        $this->datasets = new FakeDatasetRepository();
        $this->eventBus = new EventBusSpy();
        $this->repository->stored[12] = new ServiceGroup(id: new ServiceGroupId(12), name: new ServiceGroupName('web_sg'));
        $this->datasets->serviceGroupLinks = [[100, 12]];
    }

    public function testAnUnknownGroupOrOneOutOfTheActorsScopeIsNotFoundAndNothingIsDeleted(): void
    {
        $this->repository->outOfRestrictedScopeIds = [12];

        foreach ([[99, TestActingUsers::unrestricted()], [12, TestActingUsers::restricted(5)]] as [$id, $actor]) {
            try {
                $this->handler()(new DeleteServiceGroupCommand(new ServiceGroupId($id), $actor));
                self::fail('The group was found.');
            } catch (ServiceGroupNotFoundException $exception) {
                self::assertSame(['serviceGroupIds' => [$id]], $exception->criteria);
            }
        }
        self::assertSame([], $this->repository->removed);
        self::assertSame([[100, 12]], $this->datasets->serviceGroupLinks);
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(ServiceGroupDeleted::class));
    }

    public function testItDeletesTheGroupAndFiresItsDeletionWithThePollersItHeldBefore(): void
    {
        $this->repository->pollerIdsToFlag[12] = [1, 2];
        $actor = TestActingUsers::restricted(5);

        $this->handler()(new DeleteServiceGroupCommand(new ServiceGroupId(12), $actor));

        self::assertCount(1, $this->repository->removed);
        self::assertSame(12, $this->repository->removed[0]->id()->value);
        self::assertSame([], $this->datasets->serviceGroupLinks);
        $events = $this->eventBus->getDispatchedEvents(ServiceGroupDeleted::class);
        self::assertCount(1, $events);
        self::assertSame([12, 'web_sg'], [$events[0]->id->value, $events[0]->name->value]);
        self::assertSame([1, 2], array_values(array_map(static fn (PollerId $id): int => $id->value, $events[0]->previousPollerIds->toArray())));
        self::assertSame($actor, $events[0]->actor);
        self::assertEquals(new \DateTimeImmutable('2026-12-09T14:00:00+00:00'), $events[0]->firedAt);
    }

    private function handler(): DeleteServiceGroupCommandHandler
    {
        return new DeleteServiceGroupCommandHandler(
            $this->repository,
            $this->datasets,
            $this->eventBus,
            new MockClock(new \DateTimeImmutable('2026-12-09T14:00:00+00:00')),
        );
    }
}
