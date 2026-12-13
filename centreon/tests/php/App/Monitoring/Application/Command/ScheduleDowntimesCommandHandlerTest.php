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

namespace Tests\App\Monitoring\Application\Command;

use App\Monitoring\Application\Command\ScheduleDowntimesCommand;
use App\Monitoring\Application\Command\ScheduleDowntimesCommandHandler;
use App\Monitoring\Domain\Exception\EngineCommandsNotSentException;
use App\Monitoring\Domain\Exception\InvalidDowntimeWindowException;
use App\Monitoring\Domain\Exception\MonitoredGroupNotFoundException;
use App\Monitoring\Domain\Exception\MonitoredResourceNotFoundException;
use App\Monitoring\Domain\Exception\TooManyDowntimeTargetsException;
use App\Monitoring\Domain\Model\Resource\MonitoredGroupTypeEnum;
use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Security\Domain\Aggregate\ActingUser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Tests\App\Monitoring\Infrastructure\Double\EngineCommandSenderSpy;
use Tests\App\Monitoring\Infrastructure\Double\FakeMonitoredResourceRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class ScheduleDowntimesCommandHandlerTest extends TestCase
{
    private const NOW = 1_700_000_000;

    private FakeMonitoredResourceRepository $resourceRepository;

    private EngineCommandSenderSpy $engineCommandSender;

    private ScheduleDowntimesCommandHandler $handler;

    private MonitoredResource $host;

    private MonitoredResource $service;

    private MonitoredResource $otherHost;

    protected function setUp(): void
    {
        $this->resourceRepository = new FakeMonitoredResourceRepository();
        $this->engineCommandSender = new EngineCommandSenderSpy();
        $this->handler = new ScheduleDowntimesCommandHandler($this->resourceRepository, $this->engineCommandSender, new MockClock('@' . self::NOW));

        $this->host = new MonitoredResource(new MonitoredResourceId(12), 'web-01', null, pollerId: 1);
        $this->service = new MonitoredResource(new MonitoredResourceId(12, 34), 'web-01', 'ping', pollerId: 1);
        $this->otherHost = new MonitoredResource(new MonitoredResourceId(56), 'db-01', null, pollerId: 2);
        $this->resourceRepository->add($this->host);
        $this->resourceRepository->add($this->service);
        $this->resourceRepository->add($this->otherHost);
    }

    public function testItAsksTheEnginesToScheduleAFixedDowntimeOnEveryResource(): void
    {
        ($this->handler)($this->command(resources: [new MonitoredResourceId(12), new MonitoredResourceId(12, 34)], comment: '  Disk replacement  '));

        self::assertCount(1, $this->engineCommandSender->scheduledDowntimes);
        $scheduled = $this->engineCommandSender->scheduledDowntimes[0];
        // the order of the targets is no rule: each is a command of its own
        self::assertEqualsCanonicalizing([$this->host, $this->service], $scheduled['resources']);
        self::assertTrue($scheduled['window']->fixed);
        self::assertSame(self::NOW + 60, $scheduled['window']->start->getTimestamp());
        self::assertSame(self::NOW + 7260, $scheduled['window']->end->getTimestamp());
        // a fixed downtime lasts its whole window, whatever duration was given
        self::assertSame(7200, $scheduled['window']->duration);
        self::assertSame([], $this->resourceRepository->serviceLookups);
        self::assertSame('jdoe', $scheduled['author']);
        self::assertSame('Disk replacement', $scheduled['comment']);
    }

    public function testAFlexibleDowntimeKeepsItsDuration(): void
    {
        ($this->handler)($this->command(resources: [new MonitoredResourceId(12)], fixed: false, duration: 1800));

        $scheduled = $this->engineCommandSender->scheduledDowntimes[0];
        self::assertFalse($scheduled['window']->fixed);
        self::assertSame(1800, $scheduled['window']->duration);
    }

    public function testWithTheirServicesTheHostsReachEachServiceTheActorMaySeeOnce(): void
    {
        $disk = new MonitoredResource(new MonitoredResourceId(12, 35), 'web-01', 'disk', pollerId: 1);
        $hidden = new MonitoredResource(new MonitoredResourceId(12, 36), 'web-01', 'secret', pollerId: 1);
        $dbPing = new MonitoredResource(new MonitoredResourceId(56, 78), 'db-01', 'ping', pollerId: 2);
        $this->resourceRepository->add($disk);
        $this->resourceRepository->add($hidden, inRestrictedScope: false);
        $this->resourceRepository->add($dbPing);
        $this->resourceRepository->addMember(MonitoredGroupTypeEnum::Poller, 2, $this->otherHost);

        ($this->handler)($this->command(
            // the service given on its own is reached through its host too: it is scheduled once
            resources: [new MonitoredResourceId(12, 34), new MonitoredResourceId(12)],
            pollerIds: [2],
            withServices: true,
        ));

        self::assertEqualsCanonicalizing(
            [$this->service, $this->host, $this->otherHost, $disk, $dbPing],
            $this->engineCommandSender->scheduledDowntimes[0]['resources'],
        );
        // one lookup for every host reached, given one by one or through a group, bounded
        self::assertSame([[12, 56]], $this->resourceRepository->serviceLookups);
        $this->assertEveryLookupIsBounded();
    }

    public function testWithTheirServicesOnlyServiceTargetsLookNothingUp(): void
    {
        ($this->handler)($this->command(resources: [new MonitoredResourceId(12, 34)], withServices: true));

        self::assertSame([$this->service], $this->engineCommandSender->scheduledDowntimes[0]['resources']);
        self::assertSame([], $this->resourceRepository->serviceLookups);
    }

    public function testTheServicesReachedThroughTheirHostCountInTheMaximum(): void
    {
        foreach (range(1, ScheduleDowntimesCommandHandler::MAX_TARGETS - 1) as $serviceId) {
            $this->resourceRepository->add(new MonitoredResource(new MonitoredResourceId(12, 1000 + $serviceId), 'web-01', "svc-{$serviceId}", pollerId: 1));
        }

        // the host, its ping service and the others: one more than the maximum
        $this->expectException(TooManyDowntimeTargetsException::class);

        try {
            ($this->handler)($this->command(resources: [new MonitoredResourceId(12)], withServices: true));
        } finally {
            self::assertSame([], $this->engineCommandSender->scheduledDowntimes);
        }
    }

    public function testTheGroupsAndPollersAreExpandedAndEveryResourceIsScheduledOnce(): void
    {
        $this->resourceRepository->addMember(MonitoredGroupTypeEnum::HostGroup, 3, $this->host);
        $this->resourceRepository->addMember(MonitoredGroupTypeEnum::HostGroup, 3, $this->otherHost);
        $this->resourceRepository->addMember(MonitoredGroupTypeEnum::ServiceGroup, 4, $this->service);
        $this->resourceRepository->addMember(MonitoredGroupTypeEnum::Poller, 1, $this->host);

        ($this->handler)($this->command(
            resources: [new MonitoredResourceId(12, 34), new MonitoredResourceId(12, 34)],
            hostGroupIds: [3, 3],
            serviceGroupIds: [4],
            pollerIds: [1],
        ));

        self::assertEqualsCanonicalizing([$this->service, $this->host, $this->otherHost], $this->engineCommandSender->scheduledDowntimes[0]['resources']);
        self::assertEquals([[new MonitoredResourceId(12, 34)]], $this->resourceRepository->lookups);
        $expected = ['HostGroup:3', 'ServiceGroup:4', 'Poller:1'];
        $checked = [];
        $loaded = [];
        $lastCheck = null;
        $firstLoad = null;
        foreach ($this->resourceRepository->groupLookups as $index => [$method, $type, $ids]) {
            if ($method === 'findGroupsWithMembers') {
                $checked[] = $type->name . ':' . implode(',', $ids);
                $lastCheck = $index;
            } elseif ($method === 'findGroupMembers') {
                $loaded[] = $type->name . ':' . implode(',', $ids);
                $firstLoad ??= $index;
            }
        }
        self::assertEqualsCanonicalizing($expected, $checked);
        self::assertEqualsCanonicalizing($expected, $loaded);
        // every group is checked to bring something before any resource is loaded, in whichever order
        self::assertLessThan($firstLoad, $lastCheck);
        $this->assertEveryLookupIsBounded();
    }

    public function testNothingIsSentWhenOneResourceIsUnknown(): void
    {
        $this->expectException(MonitoredResourceNotFoundException::class);

        try {
            ($this->handler)($this->command(resources: [new MonitoredResourceId(12), new MonitoredResourceId(12, 999)]));
        } finally {
            self::assertSame([], $this->engineCommandSender->scheduledDowntimes);
        }
    }

    public function testNothingIsSentWhenOneResourceIsOutsideTheScopeOfARestrictedActor(): void
    {
        $this->resourceRepository->add(new MonitoredResource(new MonitoredResourceId(78), 'hidden-01', null, pollerId: 2), inRestrictedScope: false);

        $this->expectException(MonitoredResourceNotFoundException::class);

        try {
            ($this->handler)($this->command(resources: [new MonitoredResourceId(12), new MonitoredResourceId(78)], actor: TestActingUsers::restricted(7)));
        } finally {
            self::assertSame([], $this->engineCommandSender->scheduledDowntimes);
        }
    }

    /**
     * @return iterable<string, array{MonitoredGroupTypeEnum, string}>
     */
    public static function provideGroupTypes(): iterable
    {
        yield 'host group' => [MonitoredGroupTypeEnum::HostGroup, 'hostGroupIds'];

        yield 'service group' => [MonitoredGroupTypeEnum::ServiceGroup, 'serviceGroupIds'];

        yield 'poller' => [MonitoredGroupTypeEnum::Poller, 'pollerIds'];
    }

    /**
     * @param 'hostGroupIds'|'serviceGroupIds'|'pollerIds' $field
     */
    #[DataProvider('provideGroupTypes')]
    public function testNothingIsLoadedNorSentWhenAGroupBringsNothing(MonitoredGroupTypeEnum $type, string $field): void
    {
        $this->resourceRepository->addMember($type, 3, $type === MonitoredGroupTypeEnum::ServiceGroup ? $this->service : $this->host);
        $groups = ['hostGroupIds' => [], 'serviceGroupIds' => [], 'pollerIds' => []];
        $groups[$field] = [3, 4];

        try {
            ($this->handler)($this->command(...$groups));
            self::fail('A group that brings nothing must fail the request.');
        } catch (MonitoredGroupNotFoundException $exception) {
            // named as the request names the targets, so that the answer points at that field
            self::assertSame([$field => true], $exception->criteria);
        }

        self::assertSame([['findGroupsWithMembers', $type, [3, 4]]], $this->resourceRepository->groupLookups);
        self::assertSame([], $this->engineCommandSender->scheduledDowntimes);
    }

    /**
     * @param 'hostGroupIds'|'serviceGroupIds'|'pollerIds' $field
     */
    #[DataProvider('provideGroupTypes')]
    public function testNothingIsSentWhenTheGroupsAreEmptiedOnceChecked(MonitoredGroupTypeEnum $type, string $field): void
    {
        $this->resourceRepository->addMember($type, 3, $type === MonitoredGroupTypeEnum::ServiceGroup ? $this->service : $this->host);
        $this->resourceRepository->groupsEmptied = true;

        $groups = ['hostGroupIds' => [], 'serviceGroupIds' => [], 'pollerIds' => []];
        $groups[$field] = [3];

        try {
            ($this->handler)($this->command(...$groups));
            self::fail('A downtime must not be scheduled on nothing.');
        } catch (MonitoredGroupNotFoundException $exception) {
            self::assertSame([$field => true], $exception->criteria);
        }

        self::assertSame([], $this->engineCommandSender->scheduledDowntimes);
    }

    public function testAGroupWhoseResourcesAreAllOutsideTheScopeOfARestrictedActorBringsNothing(): void
    {
        $hidden = new MonitoredResource(new MonitoredResourceId(78), 'hidden-01', null, pollerId: 2);
        $this->resourceRepository->add($hidden, inRestrictedScope: false);
        $this->resourceRepository->addMember(MonitoredGroupTypeEnum::HostGroup, 3, $hidden);

        $this->expectException(MonitoredGroupNotFoundException::class);

        ($this->handler)($this->command(hostGroupIds: [3], actor: TestActingUsers::restricted(7)));
    }

    public function testAnUnrestrictedActorIsNotScopedByAcl(): void
    {
        $hidden = new MonitoredResource(new MonitoredResourceId(78), 'hidden-01', null, pollerId: 2);
        $this->resourceRepository->add($hidden, inRestrictedScope: false);
        $this->resourceRepository->addMember(MonitoredGroupTypeEnum::Poller, 2, $hidden);

        ($this->handler)($this->command(pollerIds: [2], actor: TestActingUsers::unrestricted(1)));

        self::assertSame([$hidden], $this->engineCommandSender->scheduledDowntimes[0]['resources']);
    }

    public function testMoreTargetsThanTheMaximumAreRefused(): void
    {
        foreach (range(1, ScheduleDowntimesCommandHandler::MAX_TARGETS + 1) as $hostId) {
            $host = new MonitoredResource(new MonitoredResourceId(1000 + $hostId), "host-{$hostId}", null, pollerId: 1);
            $this->resourceRepository->add($host);
            $this->resourceRepository->addMember(MonitoredGroupTypeEnum::Poller, 1, $host);
        }

        $this->expectException(TooManyDowntimeTargetsException::class);

        try {
            ($this->handler)($this->command(pollerIds: [1]));
        } finally {
            self::assertSame([], $this->engineCommandSender->scheduledDowntimes);
        }
    }

    public function testTheMaximumNumberOfTargetsIsAccepted(): void
    {
        foreach (range(1, ScheduleDowntimesCommandHandler::MAX_TARGETS) as $hostId) {
            $host = new MonitoredResource(new MonitoredResourceId(1000 + $hostId), "host-{$hostId}", null, pollerId: 1);
            $this->resourceRepository->add($host);
            $this->resourceRepository->addMember(MonitoredGroupTypeEnum::Poller, 1, $host);
            // reached twice, counted once
            $this->resourceRepository->addMember(MonitoredGroupTypeEnum::HostGroup, 3, $host);
        }

        ($this->handler)($this->command(hostGroupIds: [3], pollerIds: [1]));

        self::assertCount(ScheduleDowntimesCommandHandler::MAX_TARGETS, $this->engineCommandSender->scheduledDowntimes[0]['resources']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideMalformedCommands(): iterable
    {
        yield 'no target' => [['resources' => []]];

        yield 'a comment on two lines' => [['comment' => "first line\nsecond line"]];

        yield 'an empty comment' => [['comment' => '   ']];
    }

    /**
     * The input refuses these first: reaching the handler, they are a programming error.
     *
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('provideMalformedCommands')]
    public function testAMalformedCommandIsRefusedBeforeAnyLookup(array $arguments): void
    {
        $this->expectException(\InvalidArgumentException::class);

        try {
            /** @phpstan-ignore argument.type (the names are those of command()) */
            ($this->handler)($this->command(...[...['resources' => [new MonitoredResourceId(12)]], ...$arguments]));
        } finally {
            self::assertSame([], $this->resourceRepository->lookups);
            self::assertSame([], $this->engineCommandSender->scheduledDowntimes);
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideWindowsOverAlready(): iterable
    {
        // the clock of the handler has the last word: the request may have been valid when it was checked
        yield 'an end in the past' => [['start' => self::NOW - 7200, 'end' => self::NOW - 60]];

        yield 'an end now' => [['start' => self::NOW - 7200, 'end' => self::NOW]];
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('provideWindowsOverAlready')]
    public function testAWindowOverAlreadyNamesTheEndTimeBeforeAnyLookup(array $arguments): void
    {
        try {
            /** @phpstan-ignore argument.type (the names are those of command()) */
            ($this->handler)($this->command(...[...['resources' => [new MonitoredResourceId(12)]], ...$arguments]));
            self::fail('A window over already must be refused.');
        } catch (InvalidDowntimeWindowException $exception) {
            self::assertSame(['endTime' => true], $exception->criteria);
            self::assertSame('The end time must be in the future.', $exception->getMessage());
        }

        self::assertSame([], $this->resourceRepository->lookups);
        self::assertSame([], $this->resourceRepository->groupLookups);
        self::assertSame([], $this->engineCommandSender->scheduledDowntimes);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideMalformedWindows(): iterable
    {
        yield 'an end before the start' => [['start' => self::NOW + 7200, 'end' => self::NOW + 60], 'The end time must be after the start time.'];

        yield 'an end in 2100' => [['end' => 4_102_444_800], 'The end time must be before the year 2100.'];

        yield 'a flexible downtime without duration' => [['fixed' => false, 'duration' => null], 'A flexible downtime needs a duration.'];

        yield 'a flexible downtime of no duration' => [['fixed' => false, 'duration' => 0], 'The duration must be a positive number of seconds.'];

        yield 'a flexible downtime longer than its window' => [['fixed' => false, 'duration' => 7201], 'A flexible downtime cannot last longer than its window.'];
    }

    /**
     * The request validation refuses these first: reaching the handler, they are a broken invariant.
     *
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('provideMalformedWindows')]
    public function testAMalformedWindowIsAssertedBeforeAnyLookup(array $arguments, string $message): void
    {
        try {
            /** @phpstan-ignore argument.type (the names are those of command()) */
            ($this->handler)($this->command(...[...['resources' => [new MonitoredResourceId(12)]], ...$arguments]));
            self::fail('A malformed window must be refused.');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame($message, $exception->getMessage());
        }

        self::assertSame([], $this->resourceRepository->lookups);
        self::assertSame([], $this->resourceRepository->groupLookups);
        self::assertSame([], $this->engineCommandSender->scheduledDowntimes);
    }

    public function testAnEngineFailureReachesTheCaller(): void
    {
        $this->engineCommandSender->exception = new EngineCommandsNotSentException();

        $this->expectException(EngineCommandsNotSentException::class);

        ($this->handler)($this->command(resources: [new MonitoredResourceId(12)]));
    }

    /**
     * @param list<MonitoredResourceId> $resources
     * @param list<int> $hostGroupIds
     * @param list<int> $serviceGroupIds
     * @param list<int> $pollerIds
     */
    private function command(
        array $resources = [],
        array $hostGroupIds = [],
        array $serviceGroupIds = [],
        array $pollerIds = [],
        int $start = self::NOW + 60,
        int $end = self::NOW + 7260,
        bool $fixed = true,
        ?int $duration = 600,
        bool $withServices = false,
        string $comment = 'Disk replacement',
        ?ActingUser $actor = null,
    ): ScheduleDowntimesCommand {
        return new ScheduleDowntimesCommand(
            resources: $resources,
            hostGroupIds: $hostGroupIds,
            serviceGroupIds: $serviceGroupIds,
            pollerIds: $pollerIds,
            startTime: new \DateTimeImmutable('@' . $start),
            endTime: new \DateTimeImmutable('@' . $end),
            fixed: $fixed,
            duration: $duration,
            withServices: $withServices,
            comment: $comment,
            author: 'jdoe',
            actor: $actor ?? TestActingUsers::restricted(7),
        );
    }

    /**
     * No lookup loads more than the maximum and one: enough to tell the maximum is exceeded.
     */
    private function assertEveryLookupIsBounded(): void
    {
        self::assertNotEmpty($this->resourceRepository->limits);
        foreach ($this->resourceRepository->limits as $limit) {
            self::assertLessThanOrEqual(ScheduleDowntimesCommandHandler::MAX_TARGETS + 1, $limit);
        }
    }
}
