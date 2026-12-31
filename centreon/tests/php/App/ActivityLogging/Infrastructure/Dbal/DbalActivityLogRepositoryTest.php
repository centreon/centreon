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

namespace Tests\App\ActivityLogging\Infrastructure\Doctrine;

use App\ActivityLogging\Domain\Aggregate\ActionEnum;
use App\ActivityLogging\Domain\Aggregate\ActivityLog;
use App\ActivityLogging\Domain\Aggregate\ActivityLogId;
use App\ActivityLogging\Domain\Aggregate\Actor;
use App\ActivityLogging\Domain\Aggregate\ActorId;
use App\ActivityLogging\Domain\Aggregate\Target;
use App\ActivityLogging\Domain\Aggregate\TargetId;
use App\ActivityLogging\Domain\Aggregate\TargetName;
use App\ActivityLogging\Domain\Aggregate\TargetTypeEnum;
use App\ActivityLogging\Domain\Repository\Criteria\ActivityLogCriteria;
use App\ActivityLogging\Infrastructure\Dbal\DbalActivityLogRepository;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\SortDirectionEnum;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

final class DbalActivityLogRepositoryTest extends KernelTestCase
{
    private DbalActivityLogRepository $repository;

    protected function setUp(): void
    {
        /** @var DbalActivityLogRepository $repository */
        $repository = self::getContainer()->get(DbalActivityLogRepository::class);

        $this->repository = $repository;
    }

    public function testAdd(): void
    {
        $activityLog = new ActivityLog(
            id: null,
            action: ActionEnum::Add,
            actor: new Actor(
                id: new ActorId(1),
            ),
            target: new Target(
                id: new TargetId(1),
                name: new TargetName('foo'),
                type: TargetTypeEnum::ServiceCategory,
            ),
            performedAt: (new \DateTimeImmutable())->setTime(0, 0),
            details: [
                'foo' => 'foo_value',
                'bar' => 'bar_value',
            ],
        );

        $this->repository->add($activityLog);

        self::assertEquals($activityLog, $this->repository->find($activityLog->id()));
    }

    public function testCommandTargetIsStoredWithTheCanonicalSingularToken(): void
    {
        $activityLog = new ActivityLog(
            id: null,
            action: ActionEnum::Add,
            actor: new Actor(
                id: new ActorId(1),
            ),
            target: new Target(
                id: new TargetId(1),
                name: new TargetName('a_command'),
                type: TargetTypeEnum::Command,
            ),
            performedAt: (new \DateTimeImmutable())->setTime(0, 0),
            details: [],
        );

        $this->repository->add($activityLog);

        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $objectType = $connection->createQueryBuilder()
            ->select('object_type')
            ->from('log_action')
            ->where('action_log_id = :id')
            ->setParameter('id', $activityLog->id()->value)
            ->executeQuery()
            ->fetchOne();

        // The Administration > Logs Type filter binds ActionLog::OBJECT_TYPE_COMMAND
        // ('command'), so command activity must be stored under that exact token.
        self::assertSame('command', $objectType);
    }

    public function testAHostTemplateTargetIsStoredAsAHostLikeLegacy(): void
    {
        $activityLog = $this->logFor(TargetTypeEnum::HostTemplate, 'a_template');

        $this->repository->add($activityLog);

        self::assertSame('host', $this->storedObjectType($activityLog));
    }

    public function testAStoredHostRowReadsBackAsAHost(): void
    {
        $activityLog = $this->logFor(TargetTypeEnum::Host, 'a_host');

        $this->repository->add($activityLog);

        self::assertSame('host', $this->storedObjectType($activityLog));
        self::assertSame(TargetTypeEnum::Host, $this->repository->find($activityLog->id())?->target->type);
    }

    public function testAStoredHostCategoryRowReadsBackAsAHostCategory(): void
    {
        $activityLog = $this->logFor(TargetTypeEnum::HostCategory, 'a_category');

        $this->repository->add($activityLog);

        self::assertSame('hostcategories', $this->storedObjectType($activityLog));
        self::assertSame(TargetTypeEnum::HostCategory, $this->repository->find($activityLog->id())?->target->type);
    }

    public function testServiceTargetIsStoredWithTheCanonicalSingularToken(): void
    {
        $activityLog = new ActivityLog(
            id: null,
            action: ActionEnum::Add,
            actor: new Actor(
                id: new ActorId(1),
            ),
            target: new Target(
                id: new TargetId(1),
                name: new TargetName('a_service'),
                type: TargetTypeEnum::Service,
            ),
            performedAt: (new \DateTimeImmutable())->setTime(0, 0),
            details: [],
        );

        $this->repository->add($activityLog);

        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $objectType = $connection->createQueryBuilder()
            ->select('object_type')
            ->from('log_action')
            ->where('action_log_id = :id')
            ->setParameter('id', $activityLog->id()->value)
            ->executeQuery()
            ->fetchOne();

        self::assertSame('service', $objectType);
    }

    public function testMassChangeIsStoredAndReadBackAsTheLegacyMassChangeAction(): void
    {
        $activityLog = new ActivityLog(
            id: null,
            action: ActionEnum::MassChange,
            actor: new Actor(
                id: new ActorId(1),
            ),
            target: new Target(
                id: new TargetId(1),
                name: new TargetName('a_host'),
                type: TargetTypeEnum::Host,
            ),
            performedAt: (new \DateTimeImmutable())->setTime(0, 0),
            details: [],
        );

        $this->repository->add($activityLog);

        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $actionType = $connection->createQueryBuilder()
            ->select('action_type')
            ->from('log_action')
            ->where('action_log_id = :id')
            ->setParameter('id', $activityLog->id()->value)
            ->executeQuery()
            ->fetchOne();

        self::assertSame('mc', $actionType);
        self::assertSame(ActionEnum::MassChange, $this->repository->find($activityLog->id())?->action);
    }

    public function testFind(): void
    {
        $activityLog = new ActivityLog(
            id: null,
            action: ActionEnum::Add,
            actor: new Actor(
                id: new ActorId(1),
            ),
            target: new Target(
                id: new TargetId(1),
                name: new TargetName('foo'),
                type: TargetTypeEnum::ServiceCategory,
            ),
            performedAt: (new \DateTimeImmutable())->setTime(0, 0),
            details: [],
        );

        $this->repository->add($activityLog);

        self::assertNull($this->repository->find(new ActivityLogId(mt_rand())));
        self::assertNotNull($this->repository->find($activityLog->id()));
    }

    public function testCount(): void
    {
        $initialCount = $this->repository->count();

        $activityLog = new ActivityLog(
            id: null,
            action: ActionEnum::Add,
            actor: new Actor(
                id: new ActorId(1),
            ),
            target: new Target(
                id: new TargetId(1),
                name: new TargetName('foo'),
                type: TargetTypeEnum::ServiceCategory,
            ),
            performedAt: (new \DateTimeImmutable())->setTime(0, 0),
            details: [],
        );

        $this->repository->add($activityLog);

        $newCount = $this->repository->count();

        self::assertSame($initialCount + 1, $newCount);
    }

    public function testAddMultipleActivityLogs(): void
    {
        $initialCount = $this->repository->count();

        $activityLog1 = new ActivityLog(
            id: null,
            action: ActionEnum::Add,
            actor: new Actor(
                id: new ActorId(1),
            ),
            target: new Target(
                id: new TargetId(1),
                name: new TargetName('first'),
                type: TargetTypeEnum::ServiceCategory,
            ),
            performedAt: (new \DateTimeImmutable())->setTime(0, 0),
            details: [
                'key1' => 'value1',
            ],
        );

        $activityLog2 = new ActivityLog(
            id: null,
            action: ActionEnum::Update,
            actor: new Actor(
                id: new ActorId(2),
            ),
            target: new Target(
                id: new TargetId(2),
                name: new TargetName('second'),
                type: TargetTypeEnum::Command,
            ),
            performedAt: (new \DateTimeImmutable())->setTime(0, 0),
            details: [
                'key2' => 'value2',
            ],
        );

        $activityLog3 = new ActivityLog(
            id: null,
            action: ActionEnum::Delete,
            actor: new Actor(
                id: new ActorId(3),
            ),
            target: new Target(
                id: new TargetId(3),
                name: new TargetName('third'),
                type: TargetTypeEnum::ServiceCategory,
            ),
            performedAt: (new \DateTimeImmutable())->setTime(0, 0),
            details: [],
        );

        $this->repository->add($activityLog1, $activityLog2, $activityLog3);

        self::assertSame($initialCount + 3, $this->repository->count());

        self::assertEquals($activityLog1, $this->repository->find($activityLog1->id()));
        self::assertEquals($activityLog2, $this->repository->find($activityLog2->id()));
        self::assertEquals($activityLog3, $this->repository->find($activityLog3->id()));

        // to verify the incremental IDs
        self::assertSame($activityLog1->id()->value + 1, $activityLog2->id()->value);
        self::assertSame($activityLog2->id()->value + 1, $activityLog3->id()->value);
    }

    public function testAddWithEmptyArray(): void
    {
        $initialCount = $this->repository->count();

        $this->repository->add();

        $newCount = $this->repository->count();

        self::assertSame($initialCount, $newCount);
    }

    public function testAddAndFindWithUpdateAction(): void
    {
        $activityLog = new ActivityLog(
            id: null,
            action: ActionEnum::Update,
            actor: new Actor(
                id: new ActorId(1),
            ),
            target: new Target(
                id: new TargetId(1),
                name: new TargetName('updated-item'),
                type: TargetTypeEnum::ServiceCategory,
            ),
            performedAt: (new \DateTimeImmutable())->setTime(0, 0),
            details: [
                'old_value' => 'old',
                'new_value' => 'new',
            ],
        );

        $this->repository->add($activityLog);

        $found = $this->repository->find($activityLog->id());

        self::assertNotNull($found);
        self::assertEquals(ActionEnum::Update, $found->action);
        self::assertSame('old', $found->details['old_value']);
        self::assertSame('new', $found->details['new_value']);
    }

    /**
     * @dataProvider provideActivationActions
     */
    public function testAddAndFindWithActivationAction(ActionEnum $action): void
    {
        $activityLog = new ActivityLog(
            id: null,
            action: $action,
            actor: new Actor(
                id: new ActorId(1),
            ),
            target: new Target(
                id: new TargetId(1),
                name: new TargetName('toggled-host'),
                type: TargetTypeEnum::Host,
            ),
            performedAt: (new \DateTimeImmutable())->setTime(0, 0),
            details: [],
        );

        $this->repository->add($activityLog);

        $found = $this->repository->find($activityLog->id());

        // Round-trips the new 'enable'/'disable' legacy tokens through ACTION_VALUE_MAP both ways.
        self::assertNotNull($found);
        self::assertEquals($action, $found->action);
    }

    /**
     * @return iterable<string, array{ActionEnum}>
     */
    public static function provideActivationActions(): iterable
    {
        yield 'enable' => [ActionEnum::Enable];

        yield 'disable' => [ActionEnum::Disable];
    }

    public function testAddAndFindWithDeleteAction(): void
    {
        $activityLog = new ActivityLog(
            id: null,
            action: ActionEnum::Delete,
            actor: new Actor(
                id: new ActorId(1),
            ),
            target: new Target(
                id: new TargetId(1),
                name: new TargetName('deleted-item'),
                type: TargetTypeEnum::Command,
            ),
            performedAt: (new \DateTimeImmutable())->setTime(0, 0),
            details: [],
        );

        $this->repository->add($activityLog);

        $found = $this->repository->find($activityLog->id());

        self::assertNotNull($found);
        self::assertEquals(ActionEnum::Delete, $found->action);
        self::assertEmpty($found->details);
    }

    public function testAddWithoutDetails(): void
    {
        $activityLog = new ActivityLog(
            id: null,
            action: ActionEnum::Add,
            actor: new Actor(
                id: new ActorId(1),
            ),
            target: new Target(
                id: new TargetId(1),
                name: new TargetName('no-details'),
                type: TargetTypeEnum::ServiceCategory,
            ),
            performedAt: (new \DateTimeImmutable())->setTime(0, 0),
            details: [],
        );

        $this->repository->add($activityLog);

        $found = $this->repository->find($activityLog->id());

        self::assertNotNull($found);
        self::assertEmpty($found->details);
    }

    public function testAddWithMultipleDetails(): void
    {
        $details = [
            'field1' => 'value1',
            'field2' => 'value2',
            'field3' => 'value3',
            'field4' => 'value4',
            'field5' => 'value5',
        ];

        $activityLog = new ActivityLog(
            id: null,
            action: ActionEnum::Add,
            actor: new Actor(
                id: new ActorId(1),
            ),
            target: new Target(
                id: new TargetId(1),
                name: new TargetName('multiple-details'),
                type: TargetTypeEnum::ServiceCategory,
            ),
            performedAt: (new \DateTimeImmutable())->setTime(0, 0),
            details: $details,
        );

        $this->repository->add($activityLog);

        $found = $this->repository->find($activityLog->id());

        self::assertNotNull($found);
        self::assertCount(5, $found->details);
        foreach ($details as $key => $value) {
            self::assertArrayHasKey($key, $found->details);
            self::assertSame($value, $found->details[$key]);
        }
    }

    public function testItHidesLogsWithoutTargetOrWithUnknownTypeOrAction(): void
    {
        $tag = $this->tag();
        $visibleId = $this->insertLog(['object_name' => "{$tag}:visible"]);
        $hiddenIds = [
            $this->insertLog(['object_name' => "{$tag}:no-target", 'object_id' => 0]),
            $this->insertLog(['object_name' => "{$tag}:unknown-type", 'object_type' => 'unknown']),
            $this->insertLog(['object_name' => "{$tag}:unknown-action", 'action_type' => 'unknown']),
        ];

        self::assertSame([$visibleId], $this->foundIds(ActivityLogCriteria::unscoped()->withName($tag)));
        self::assertNotNull($this->repository->find(new ActivityLogId($visibleId)));
        foreach ($hiddenIds as $hiddenId) {
            self::assertNull($this->repository->find(new ActivityLogId($hiddenId)));
        }
    }

    public function testItFindsTheHistoryOfATargetUpToALog(): void
    {
        $objectId = random_int(1_000_000, 1_999_999_999);
        $target = ['object_id' => $objectId, 'object_type' => 'command', 'object_name' => $this->tag()];
        $oldest = $this->insertLog([...$target, 'action_log_date' => 1000, 'action_type' => 'a']);
        $this->insertDetails($oldest, ['command_line' => 'v1', 'command_type' => '2']);
        $otherToken = $this->insertLog([...$target, 'object_type' => 'commands', 'action_log_date' => 2000, 'action_type' => 'disable']);
        $this->insertDetails($otherToken, ['command_line' => 'v2']);
        $requested = $this->insertLog([...$target, 'action_log_date' => 2000, 'action_type' => 'c']);
        $this->insertDetails($requested, ['z_last_alphabetically' => 'z', 'command_line' => 'v3', 'a_first_alphabetically' => 'a']);
        $sameDateAfter = $this->insertLog([...$target, 'action_log_date' => 2000]);
        $this->insertLog([...$target, 'action_log_date' => 3000]);
        $this->insertLog([...$target, 'object_type' => 'host', 'action_log_date' => 1500]);
        $this->insertLog([...$target, 'object_id' => $objectId + 1, 'action_log_date' => 1500]);
        $this->insertLog([...$target, 'action_type' => 'unknown', 'action_log_date' => 1500]);

        $log = $this->repository->find(new ActivityLogId($requested));
        self::assertNotNull($log);
        self::assertSame(['z_last_alphabetically', 'command_line', 'a_first_alphabetically'], array_keys($log->details));

        $history = $this->repository->findHistory($log)->toArray();

        self::assertSame([$oldest, $otherToken, $requested], array_map(static fn (ActivityLog $entry): int => $entry->id()->value, array_values($history)));
        self::assertSame(
            [['command_line' => 'v1', 'command_type' => '2'], ['command_line' => 'v2'], ['z_last_alphabetically' => 'z', 'command_line' => 'v3', 'a_first_alphabetically' => 'a']],
            array_map(static fn (ActivityLog $entry): array => $entry->details, array_values($history)),
        );
        self::assertNotContains($sameDateAfter, array_map(static fn (ActivityLog $entry): int => $entry->id()->value, $history));
    }

    public function testItOrdersByDateThenIdInBothDirections(): void
    {
        $tag = $this->tag();
        $oldest = $this->insertLog(['object_name' => $tag, 'action_log_date' => 1000]);
        $sameDateFirst = $this->insertLog(['object_name' => $tag, 'action_log_date' => 2000]);
        $sameDateLast = $this->insertLog(['object_name' => $tag, 'action_log_date' => 2000]);
        $criteria = ActivityLogCriteria::unscoped()->withName($tag);

        self::assertSame([$sameDateLast, $sameDateFirst, $oldest], $this->foundIds($criteria));
        self::assertSame([$sameDateLast, $sameDateFirst, $oldest], $this->foundIds($criteria->withSort('date', SortDirectionEnum::DESC)));
        self::assertSame([$oldest, $sameDateFirst, $sameDateLast], $this->foundIds($criteria->withSort('date', SortDirectionEnum::ASC)));
        self::assertSame([$sameDateFirst], $this->foundIds($criteria->withPagination(new Pagination(2, 1))));
    }

    public function testItSearchesNamesContainingTheTextLiterally(): void
    {
        $tag = $this->tag();
        $percent = $this->insertLog(['object_name' => "{$tag}:50%"]);
        $this->insertLog(['object_name' => "{$tag}:50x"]);
        $underscore = $this->insertLog(['object_name' => "{$tag}:a_b"]);
        $this->insertLog(['object_name' => "{$tag}:aXb"]);
        $backslash = $this->insertLog(['object_name' => "{$tag}:c\\d"]);
        $this->insertLog(['object_name' => "{$tag}:c%d"]);
        $mixedCase = $this->insertLog(['object_name' => "{$tag}:Case"]);
        $encoded = $this->insertLog(['object_name' => "{$tag}:x#S#y&amp;z"]);
        $criteria = ActivityLogCriteria::unscoped();

        self::assertSame([$percent], $this->foundIds($criteria->withName("{$tag}:50%")));
        self::assertSame([$underscore], $this->foundIds($criteria->withName("{$tag}:a_b")));
        self::assertSame([$backslash], $this->foundIds($criteria->withName("{$tag}:c\\")));
        self::assertSame([$mixedCase], $this->foundIds($criteria->withName("{$tag}:cASE")));
        self::assertSame([$encoded], $this->foundIds($criteria->withName("{$tag}:x#S#y&amp;")));
        self::assertSame([], $this->foundIds($criteria->withName("{$tag}:x/y&")));
        self::assertSame("{$tag}:x/y&z", $this->repository->findAll($criteria->withName("{$tag}:x#S#"))->toArray()[0]->target->name->value);
    }

    public function testItMapsEveryTypeTokenAndFiltersOnAllTokensOfAType(): void
    {
        $tag = $this->tag();
        $expected = [];
        foreach ($this->typeTokens() as $token => $type) {
            $expected[$this->insertLog(['object_name' => $tag, 'object_type' => $token])] = $type;
        }

        $types = [];
        foreach ($this->repository->findAll(ActivityLogCriteria::unscoped()->withName($tag)) as $log) {
            $types[$log->id()->value] = $log->target->type;
        }
        ksort($types);

        self::assertSame($expected, $types);

        $commandsAndResources = array_keys(array_filter(
            $expected,
            static fn (TargetTypeEnum $type): bool => in_array($type, [TargetTypeEnum::Command, TargetTypeEnum::Resource], true),
        ));
        self::assertCount(4, $commandsAndResources);
        self::assertSame(
            array_reverse($commandsAndResources),
            $this->foundIds(ActivityLogCriteria::unscoped()->withName($tag)->withTargetTypes(TargetTypeEnum::Command, TargetTypeEnum::Resource)),
        );
    }

    public function testItStoresASystemChangeWithoutActor(): void
    {
        $tag = $this->tag();
        $systemChange = new ActivityLog(
            id: null,
            action: ActionEnum::Update,
            actor: null,
            target: new Target(id: new TargetId(1), name: new TargetName($tag), type: TargetTypeEnum::Host),
            performedAt: (new \DateTimeImmutable())->setTime(0, 0),
        );
        $this->repository->add($systemChange);

        self::assertNull($this->storedColumn($systemChange, 'log_contact_id'));
        self::assertNull($this->repository->find($systemChange->id())?->actor);
    }

    public function testItFiltersOnActorsTargetIdActionsAndInclusiveDates(): void
    {
        $tag = $this->tag();
        $first = $this->insertLog(['object_name' => $tag, 'log_contact_id' => 1, 'object_id' => 10, 'action_type' => 'a', 'action_log_date' => 1000]);
        $second = $this->insertLog(['object_name' => $tag, 'log_contact_id' => 2, 'object_id' => 10, 'action_type' => 'c', 'action_log_date' => 2000]);
        $third = $this->insertLog(['object_name' => $tag, 'log_contact_id' => 3, 'object_id' => 11, 'action_type' => 'd', 'action_log_date' => 3000]);
        $criteria = ActivityLogCriteria::unscoped()->withName($tag);

        self::assertSame([$third, $first], $this->foundIds($criteria->withActorIds(new ActorId(1), new ActorId(3))));
        self::assertSame([$second, $first], $this->foundIds($criteria->withTargetId(new TargetId(10))));
        self::assertSame([$third, $second], $this->foundIds($criteria->withActions(ActionEnum::Update, ActionEnum::Delete)));
        self::assertSame(
            [$third, $second],
            $this->foundIds($criteria->withDateFrom(new \DateTimeImmutable('@2000'))),
        );
        self::assertSame(
            [$second, $first],
            $this->foundIds($criteria->withDateTo(new \DateTimeImmutable('@2000'))),
        );
        self::assertSame(
            [$second],
            $this->foundIds($criteria->withDateFrom(new \DateTimeImmutable('@2000'))->withDateTo(new \DateTimeImmutable('@2000'))),
        );
        self::assertSame(
            [],
            $this->foundIds($criteria->withDateFrom(new \DateTimeImmutable('@3000'))->withDateTo(new \DateTimeImmutable('@1000'))),
        );
    }

    public function testItFindsTheActorIdsOfVisibleLogsOnce(): void
    {
        $tag = $this->tag();
        $twice = random_int(1_000_000, 1_999_999_999);
        $once = $twice + 1;
        $withoutTarget = $twice + 2;
        $withUnknownType = $twice + 3;
        $withUnknownAction = $twice + 4;
        $this->insertLog(['object_name' => $tag, 'log_contact_id' => $twice]);
        $this->insertLog(['object_name' => $tag, 'log_contact_id' => $twice, 'object_type' => 'command']);
        $this->insertLog(['object_name' => $tag, 'log_contact_id' => $once]);
        $this->insertLog(['object_name' => $tag, 'log_contact_id' => null]);
        $this->insertLog(['object_name' => $tag, 'log_contact_id' => 0]);
        $this->insertLog(['object_name' => $tag, 'log_contact_id' => $withoutTarget, 'object_id' => 0]);
        $this->insertLog(['object_name' => $tag, 'log_contact_id' => $withUnknownType, 'object_type' => 'unknown']);
        $this->insertLog(['object_name' => $tag, 'log_contact_id' => $withUnknownAction, 'action_type' => 'unknown']);

        $foundIds = array_map(static fn (ActorId $id): int => $id->value, $this->repository->findActorIds()->toArray());
        $insertedIds = [$twice, $once, $withoutTarget, $withUnknownType, $withUnknownAction];
        $foundInsertedIds = array_values(array_filter($foundIds, static fn (int $id): bool => in_array($id, $insertedIds, true)));
        sort($foundInsertedIds);

        self::assertSame([$twice, $once], $foundInsertedIds);
    }

    /**
     * A value longer than the TEXT column is cut to fit, on a character boundary, instead of making the insert fail.
     */
    public function testAValueTooLongForTheColumnIsCutToFit(): void
    {
        // 2 bytes per character, 80,000 bytes in all: the cut cannot fall on the 65,535th byte without splitting one.
        $tooLong = str_repeat('é', 40000);
        $activityLog = new ActivityLog(
            id: null,
            action: ActionEnum::Add,
            actor: new Actor(id: new ActorId(1)),
            target: new Target(
                id: new TargetId(1),
                name: new TargetName('too-long-detail'),
                type: TargetTypeEnum::ServiceCategory,
            ),
            performedAt: (new \DateTimeImmutable())->setTime(0, 0),
            details: ['macroValue' => $tooLong, 'other' => 'kept'],
        );

        $this->repository->add($activityLog);

        $found = $this->repository->find($activityLog->id());
        self::assertNotNull($found);
        self::assertSame(str_repeat('é', 32767), $found->details['macroValue']);
        self::assertSame('kept', $found->details['other']);
    }

    /**
     * @return array<string, TargetTypeEnum>
     */
    private function typeTokens(): array
    {
        return [
            'command' => TargetTypeEnum::Command,
            'commands' => TargetTypeEnum::Command,
            'timeperiod' => TargetTypeEnum::TimePeriod,
            'contact' => TargetTypeEnum::Contact,
            'contactgroup' => TargetTypeEnum::ContactGroup,
            'host' => TargetTypeEnum::Host,
            'hostgroup' => TargetTypeEnum::HostGroup,
            'service' => TargetTypeEnum::Service,
            'servicegroup' => TargetTypeEnum::ServiceGroup,
            'traps' => TargetTypeEnum::Trap,
            'traps_group' => TargetTypeEnum::TrapGroup,
            'escalation' => TargetTypeEnum::Escalation,
            'host dependency' => TargetTypeEnum::HostDependency,
            'hostgroup dependency' => TargetTypeEnum::HostGroupDependency,
            'service dependency' => TargetTypeEnum::ServiceDependency,
            'servicegroup dependency' => TargetTypeEnum::ServiceGroupDependency,
            'metaservice dependency' => TargetTypeEnum::MetaServiceDependency,
            'poller' => TargetTypeEnum::Poller,
            'engine' => TargetTypeEnum::Engine,
            'broker' => TargetTypeEnum::Broker,
            'resources' => TargetTypeEnum::Resource,
            'resource' => TargetTypeEnum::Resource,
            'meta' => TargetTypeEnum::MetaService,
            'access group' => TargetTypeEnum::AccessGroup,
            'menu access' => TargetTypeEnum::MenuAccess,
            'resource access' => TargetTypeEnum::ResourceAccess,
            'action access' => TargetTypeEnum::ActionAccess,
            'manufacturer' => TargetTypeEnum::Manufacturer,
            'hostcategories' => TargetTypeEnum::HostCategory,
            'servicecategories' => TargetTypeEnum::ServiceCategory,
            'hostseverity' => TargetTypeEnum::HostSeverity,
            'serviceseverity' => TargetTypeEnum::ServiceSeverity,
        ];
    }

    private function tag(): string
    {
        return Uuid::v4()->toRfc4122();
    }

    /**
     * @param array<string, int|string|null> $columns
     */
    private function insertLog(array $columns): int
    {
        $connection = $this->realtimeConnection();
        $connection->insert('log_action', [
            'action_log_date' => 1_700_000_000,
            'object_type' => 'host',
            'object_id' => 1,
            'action_type' => 'a',
            'log_contact_id' => 1,
            ...$columns,
        ]);

        return (int) $connection->lastInsertId();
    }

    /**
     * @param array<string, string> $details
     */
    private function insertDetails(int $logId, array $details): void
    {
        foreach ($details as $field => $value) {
            $this->realtimeConnection()->insert('log_action_modification', [
                'action_log_id' => $logId,
                'field_name' => $field,
                'field_value' => $value,
            ]);
        }
    }

    /**
     * @return list<int>
     */
    private function foundIds(ActivityLogCriteria $criteria): array
    {
        return array_values(array_map(
            static fn (ActivityLog $log): int => $log->id()->value,
            $this->repository->findAll($criteria)->toArray(),
        ));
    }

    private function storedColumn(ActivityLog $activityLog, string $column): mixed
    {
        return $this->realtimeConnection()->createQueryBuilder()
            ->select($column)
            ->from('log_action')
            ->where('action_log_id = :id')
            ->setParameter('id', $activityLog->id()->value)
            ->executeQuery()
            ->fetchOne();
    }

    private function realtimeConnection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        \assert($connection instanceof Connection);

        return $connection;
    }

    private function logFor(TargetTypeEnum $type, string $name): ActivityLog
    {
        return new ActivityLog(
            id: null,
            action: ActionEnum::Delete,
            actor: new Actor(id: new ActorId(1)),
            target: new Target(id: new TargetId(1), name: new TargetName($name), type: $type),
            performedAt: (new \DateTimeImmutable())->setTime(0, 0),
            details: [],
        );
    }

    private function storedObjectType(ActivityLog $activityLog): mixed
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.realtime_connection');

        return $connection->createQueryBuilder()
            ->select('object_type')
            ->from('log_action')
            ->where('action_log_id = :id')
            ->setParameter('id', $activityLog->id()->value)
            ->executeQuery()
            ->fetchOne();
    }
}
