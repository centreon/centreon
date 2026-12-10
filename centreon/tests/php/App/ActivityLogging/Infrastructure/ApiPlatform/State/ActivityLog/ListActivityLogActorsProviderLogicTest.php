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

namespace Tests\App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog;

use ApiPlatform\Metadata\GetCollection;
use App\ActivityLogging\Domain\Aggregate\ActionEnum;
use App\ActivityLogging\Domain\Aggregate\ActivityLog;
use App\ActivityLogging\Domain\Aggregate\Actor;
use App\ActivityLogging\Domain\Aggregate\ActorId;
use App\ActivityLogging\Domain\Aggregate\Target;
use App\ActivityLogging\Domain\Aggregate\TargetId;
use App\ActivityLogging\Domain\Aggregate\TargetName;
use App\ActivityLogging\Domain\Aggregate\TargetTypeEnum;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogActorOutput;
use App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog\ActivityLogActorOutputTransformer;
use App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog\ListActivityLogActorsProvider;
use App\MonitoringConfiguration\Domain\Aggregate\NotificationContact\NotificationContactName;
use PHPUnit\Framework\TestCase;
use Tests\App\ActivityLogging\Infrastructure\Double\FakeActivityLogRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeNotificationContactRepository;

/**
 * The provider's own logic, with fakes: which actors are listed and in which order. The wiring and the wire
 * format are pinned by {@see ListActivityLogActorsProviderTest}, the actor ids SQL by the repository's
 * integration test.
 */
final class ListActivityLogActorsProviderLogicTest extends TestCase
{
    private FakeActivityLogRepository $repository;

    private FakeNotificationContactRepository $contactRepository;

    protected function setUp(): void
    {
        $this->repository = new FakeActivityLogRepository();
        $this->contactRepository = new FakeNotificationContactRepository();
    }

    public function testItLeavesOutDeletedContacts(): void
    {
        $this->addLogsMadeBy(1, 2);
        $this->contactRepository->names[1] = new NotificationContactName('admin');

        self::assertEquals([new ActivityLogActorOutput(1, 'admin')], $this->provide());
    }

    public function testItSortsActorsByNameThenId(): void
    {
        $this->addLogsMadeBy(1, 2, 3, 4, 5);
        $this->contactRepository->names = [
            1 => new NotificationContactName('user10'),
            2 => new NotificationContactName('User2'),
            3 => new NotificationContactName('same'),
            4 => new NotificationContactName('Admin'),
            5 => new NotificationContactName('same'),
        ];

        self::assertEquals(
            [
                new ActivityLogActorOutput(4, 'Admin'),
                new ActivityLogActorOutput(3, 'same'),
                new ActivityLogActorOutput(5, 'same'),
                new ActivityLogActorOutput(2, 'User2'),
                new ActivityLogActorOutput(1, 'user10'),
            ],
            $this->provide(),
        );
    }

    /**
     * @return list<ActivityLogActorOutput>
     */
    private function provide(): array
    {
        return (new ListActivityLogActorsProvider($this->repository, $this->contactRepository, new ActivityLogActorOutputTransformer()))->provide(new GetCollection());
    }

    private function addLogsMadeBy(int ...$contactIds): void
    {
        // read back in reverse, so that the actors never come already sorted by name or by id
        foreach (array_reverse($contactIds) as $contactId) {
            $this->repository->add(new ActivityLog(
                id: null,
                action: ActionEnum::Update,
                actor: new Actor(new ActorId($contactId)),
                target: new Target(id: new TargetId(1), name: new TargetName('host'), type: TargetTypeEnum::Host),
                performedAt: new \DateTimeImmutable(),
            ));
        }
    }
}
