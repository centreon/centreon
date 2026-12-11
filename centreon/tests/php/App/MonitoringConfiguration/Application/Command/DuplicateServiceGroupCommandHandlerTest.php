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

use App\MonitoringConfiguration\Application\Command\DuplicateServiceGroupCommand;
use App\MonitoringConfiguration\Application\Command\DuplicateServiceGroupCommandHandler;
use App\MonitoringConfiguration\Domain\Aggregate\GeoCoordinates;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroup;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupAlias;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupComment;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupName;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceTemplatePair;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplate\ServiceTemplateId;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupDuplicated;
use App\MonitoringConfiguration\Domain\Exception\DuplicatedServiceGroupNameTooLongException;
use App\MonitoringConfiguration\Domain\Exception\ServiceGroupAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\ServiceGroupNotFoundException;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceGroupRepository;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;
use Tests\App\Shared\Double\EventBusSpy;

final class DuplicateServiceGroupCommandHandlerTest extends TestCase
{
    private FakeServiceGroupRepository $repository;

    private FakeResourceAccessRepository $resourceAccess;

    private EventBusSpy $eventBus;

    protected function setUp(): void
    {
        $this->repository = new FakeServiceGroupRepository();
        $this->resourceAccess = new FakeResourceAccessRepository();
        $this->eventBus = new EventBusSpy();
        $this->repository->nextId = 40;
        $this->repository->stored[12] = new ServiceGroup(
            id: new ServiceGroupId(12),
            name: new ServiceGroupName('web_sg'),
            alias: new ServiceGroupAlias('Web'),
            geoCoordinates: new GeoCoordinates('45.76', '4.83'),
            comment: new ServiceGroupComment('Front'),
            isActivated: false,
            services: new Collection([new HostServicePair(new HostId(3), new ServiceId(10))], HostServicePair::class),
            serviceTemplates: new Collection([new ServiceTemplatePair(new HostTemplateId(5), new ServiceTemplateId(50))], ServiceTemplatePair::class),
        );
    }

    public function testAnUnknownGroupOrOneOutOfTheActorsScopeIsNotFoundAndNothingIsCopied(): void
    {
        $this->repository->outOfRestrictedScopeIds = [12];

        foreach ([[99, TestActingUsers::unrestricted()], [12, TestActingUsers::restricted(5)]] as [$id, $actor]) {
            try {
                $this->handler()(new DuplicateServiceGroupCommand(new ServiceGroupId($id), $actor));
                self::fail('The group was found.');
            } catch (ServiceGroupNotFoundException $exception) {
                self::assertSame(['serviceGroupIds' => [$id]], $exception->criteria);
            }
        }
        self::assertSame([], $this->repository->added);
        self::assertSame([], $this->resourceAccess->duplicatedServiceGroupAccess);
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(ServiceGroupDuplicated::class));
    }

    public function testTheCopyTakesTheFirstFreeSuffixEveryValueAndRelationAndWritesNoAclLink(): void
    {
        $this->repository->names = [1 => 'WEB_SG_1'];
        $this->repository->pollerIdsToFlag[40] = [4];
        $this->resourceAccess->serviceGroupRuleIds[12] = [20];
        $actor = TestActingUsers::restricted(5);

        $this->handler()(new DuplicateServiceGroupCommand(new ServiceGroupId(12), $actor));

        self::assertCount(1, $this->repository->added);
        $copy = $this->repository->added[0];
        self::assertSame(
            [40, 'web_sg_2', 'Web', '45.76,4.83', 'Front', false],
            [$copy->id()->value, $copy->name->value, $copy->alias?->value, (string) $copy->geoCoordinates, $copy->comment?->value, $copy->isActivated],
        );
        self::assertSame([[3, 10]], array_map(static fn (HostServicePair $pair): array => [$pair->hostId->value, $pair->serviceId->value], $copy->services->toArray()));
        self::assertSame([[5, 50]], array_map(static fn (ServiceTemplatePair $pair): array => [$pair->hostTemplateId->value, $pair->serviceTemplateId->value], $copy->serviceTemplates->toArray()));
        self::assertSame([], $this->resourceAccess->duplicatedServiceGroupAccess);
        $events = $this->eventBus->getDispatchedEvents(ServiceGroupDuplicated::class);
        self::assertCount(1, $events);
        self::assertSame([40, 'web_sg_2', 12], [$events[0]->id->value, $events[0]->name->value, $events[0]->sourceId->value]);
        self::assertSame([4], array_values(array_map(static fn (PollerId $id): int => $id->value, $events[0]->pollerIds->toArray())));
        self::assertCount(0, $events[0]->resourceAccessRuleIds);
        self::assertSame($actor, $events[0]->actor);
        self::assertEquals(new \DateTimeImmutable('2026-12-09T15:00:00+00:00'), $events[0]->firedAt);
    }

    public function testOnCloudTheEventCarriesEveryRuleOfTheSource(): void
    {
        $this->resourceAccess->serviceGroupRuleIds[12] = [20, 21];

        $this->handler(isCloudPlatform: true)(new DuplicateServiceGroupCommand(new ServiceGroupId(12), TestActingUsers::restricted(5)));

        $events = $this->eventBus->getDispatchedEvents(ServiceGroupDuplicated::class);
        self::assertSame([20, 21], array_values(array_map(static fn (AccessGroupId $id): int => $id->value, $events[0]->resourceAccessRuleIds->toArray())));
        self::assertSame('web_sg_1', $events[0]->name->value);
    }

    public function testANameTooLongOnceSuffixedIsRefusedAndNothingIsCopied(): void
    {
        $this->repository->stored[12] = new ServiceGroup(id: new ServiceGroupId(12), name: new ServiceGroupName(str_repeat('n', 199)));

        try {
            $this->handler()(new DuplicateServiceGroupCommand(new ServiceGroupId(12), TestActingUsers::unrestricted()));
            self::fail('The copy was named.');
        } catch (DuplicatedServiceGroupNameTooLongException) {
        }
        self::assertSame([], $this->repository->added);
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(ServiceGroupDuplicated::class));
    }

    public function testEverySuffixTakenIsAConflict(): void
    {
        foreach (range(1, 999) as $index) {
            $this->repository->names[$index] = "web_sg_{$index}";
        }

        try {
            $this->handler()(new DuplicateServiceGroupCommand(new ServiceGroupId(12), TestActingUsers::unrestricted()));
            self::fail('The copy was named.');
        } catch (ServiceGroupAlreadyExistsException $exception) {
            self::assertSame('Every name from "web_sg_1" to "web_sg_999" is already used by a service group.', $exception->getMessage());
        }
        self::assertSame([], $this->repository->added);
    }

    private function handler(bool $isCloudPlatform = false): DuplicateServiceGroupCommandHandler
    {
        return new DuplicateServiceGroupCommandHandler(
            $this->repository,
            $this->resourceAccess,
            $this->eventBus,
            new MockClock(new \DateTimeImmutable('2026-12-09T15:00:00+00:00')),
            $isCloudPlatform,
        );
    }
}
