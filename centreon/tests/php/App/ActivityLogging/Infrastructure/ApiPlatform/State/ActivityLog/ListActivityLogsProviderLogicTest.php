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
use ApiPlatform\State\Pagination\Pagination;
use App\ActivityLogging\Domain\Aggregate\ActionEnum;
use App\ActivityLogging\Domain\Aggregate\ActivityLog;
use App\ActivityLogging\Domain\Aggregate\ActivityLogId;
use App\ActivityLogging\Domain\Aggregate\Actor;
use App\ActivityLogging\Domain\Aggregate\ActorId;
use App\ActivityLogging\Domain\Aggregate\ServiceParent;
use App\ActivityLogging\Domain\Aggregate\ServiceParentTypeEnum;
use App\ActivityLogging\Domain\Aggregate\Target;
use App\ActivityLogging\Domain\Aggregate\TargetId;
use App\ActivityLogging\Domain\Aggregate\TargetName;
use App\ActivityLogging\Domain\Aggregate\TargetTypeEnum;
use App\ActivityLogging\Domain\Repository\Criteria\ActivityLogCriteria;
use App\ActivityLogging\Domain\Service\ServiceParentResolver;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogActorOutput;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogResource;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogTargetOutput;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogTargetParentOutput;
use App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog\ActivityLogPartialPaginator;
use App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog\ActivityLogResourceTransformer;
use App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog\ListActivityLogsProvider;
use App\MonitoringConfiguration\Domain\Aggregate\Host\Host;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostAddress;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostName;
use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroup;
use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupName;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\NotificationContact\NotificationContactName;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\SortDirectionEnum;
use App\Shared\Infrastructure\ApiPlatform\State\PaginationResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Tests\App\ActivityLogging\Infrastructure\Double\FakeActivityLogRepository;
use Tests\App\ActivityLogging\Infrastructure\Double\FakeServiceParentRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeHostGroupRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeHostRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeNotificationContactRepository;
use Tests\App\Shared\Double\FakeOptionRepository;

/**
 * The provider's own logic, with fakes: how the query parameters become a criteria (or a 400), and the
 * names a listed log shows besides its own (actor, service parents), looked up once per page. The wiring
 * and the wire format are pinned by {@see ListActivityLogsProviderTest}, the SQL by the repositories'
 * integration tests.
 */
final class ListActivityLogsProviderLogicTest extends TestCase
{
    private const TYPE_VALUES = '"Command", "TimePeriod", "Contact", "ContactGroup", "Host", "HostGroup", "Service", "ServiceGroup", '
        . '"Trap", "TrapGroup", "Escalation", "HostDependency", "HostGroupDependency", "ServiceDependency", "ServiceGroupDependency", '
        . '"MetaServiceDependency", "Poller", "Engine", "Broker", "Resource", "MetaService", "AccessGroup", "MenuAccess", '
        . '"ResourceAccess", "ActionAccess", "Manufacturer", "HostCategory", "ServiceCategory", "HostSeverity", "ServiceSeverity"';

    private FakeActivityLogRepository $repository;

    private FakeServiceParentRepository $serviceParentRepository;

    private FakeHostRepository $hostRepository;

    private FakeHostGroupRepository $hostGroupRepository;

    private FakeNotificationContactRepository $contactRepository;

    protected function setUp(): void
    {
        $this->repository = new FakeActivityLogRepository();
        $this->serviceParentRepository = new FakeServiceParentRepository();
        $this->hostRepository = new FakeHostRepository();
        $this->hostGroupRepository = new FakeHostGroupRepository();
        $this->contactRepository = new FakeNotificationContactRepository();
    }

    public function testItRejectsAnUnknownSortKeyOrDirection(): void
    {
        $this->assertBadRequest(['sort' => ['name' => 'asc']], 'Cannot sort on "name", allowed fields are: date.');
        $this->assertBadRequest(['sort' => ['date' => 'up']], 'The sort direction of "date" must be "asc" or "desc".');

        $this->provide(['sort' => ['date' => 'asc']]);
        self::assertSame(['date' => SortDirectionEnum::ASC], $this->requestedCriteria()->getSort());
    }

    public function testItRejectsANameFilterWithoutOperator(): void
    {
        $this->assertBadRequest(['object_name' => 'cpu'], 'The "object_name" filter must use the "object_name[lk]=value" format.');

        $this->provide(['object_name' => ['lk' => 'cpu']]);
        self::assertSame('cpu', $this->requestedCriteria()->getName());

        $this->provide(['object_name' => ['eq' => 'cpu', 'lk' => '']]);
        self::assertNull($this->requestedCriteria()->getName());
    }

    public function testItAcceptsSingleAndRepeatedListFilters(): void
    {
        $this->provide(['actor_id' => '3', 'target_type' => 'Host', 'action' => 'Add']);
        $criteria = $this->requestedCriteria();
        self::assertEquals([new ActorId(3)], $criteria->getActorIds());
        self::assertSame([TargetTypeEnum::Host], $criteria->getTargetTypes());
        self::assertSame([ActionEnum::Add], $criteria->getActions());

        $this->provide([
            'actor_id' => ['3', '', '4'],
            'target_type' => ['Host', '', 'Service'],
            'action' => ['Add', '', 'Delete'],
        ]);
        $criteria = $this->requestedCriteria();
        self::assertEquals([new ActorId(3), new ActorId(4)], $criteria->getActorIds());
        self::assertSame([TargetTypeEnum::Host, TargetTypeEnum::Service], $criteria->getTargetTypes());
        self::assertSame([ActionEnum::Add, ActionEnum::Delete], $criteria->getActions());

        $this->provide(['actor_id' => '', 'target_type' => [''], 'action' => '']);
        $criteria = $this->requestedCriteria();
        self::assertSame([], $criteria->getActorIds());
        self::assertSame([], $criteria->getTargetTypes());
        self::assertSame([], $criteria->getActions());
    }

    /**
     * @param string|list<string> $actorId
     */
    #[DataProvider('provideInvalidActorIds')]
    public function testItRejectsANonPositiveActorId(string|array $actorId): void
    {
        $this->assertBadRequest(['actor_id' => $actorId], 'The "actor_id" filter must be a positive integer.');
    }

    /**
     * @return iterable<string, array{string|list<string>}>
     */
    public static function provideInvalidActorIds(): iterable
    {
        yield 'zero, a system change' => ['0'];

        yield 'negative' => ['-1'];

        yield 'not a number' => ['abc'];

        yield 'one invalid value among valid ones' => [['1', '0']];
    }

    public function testItReadsAnActorIdLikeTheOtherPositiveIntegerFilters(): void
    {
        $this->provide(['actor_id' => '1.5']);

        self::assertEquals([new ActorId(1)], $this->requestedCriteria()->getActorIds());
    }

    public function testItRejectsAnUnknownTargetTypeOrHostTemplate(): void
    {
        foreach (['HostTemplate', 'host', 'Unknown', ['Host', 'HostTemplate']] as $targetType) {
            $this->assertBadRequest(['target_type' => $targetType], 'The "target_type" filter must be one of ' . self::TYPE_VALUES . '.');
        }
    }

    public function testItRejectsAnInvalidTargetId(): void
    {
        foreach (['', '0', 'abc', ['7']] as $targetId) {
            $this->assertBadRequest(['target_id' => $targetId], 'The "target_id" filter must be a positive integer.');
        }

        $this->provide(['target_id' => '7']);
        self::assertEquals(new TargetId(7), $this->requestedCriteria()->getTargetId());
    }

    public function testItFindsTheMassChangesWhenFilteringOnUpdates(): void
    {
        $this->provide(['action' => ['Add', 'Update']]);

        self::assertSame([ActionEnum::Add, ActionEnum::Update, ActionEnum::MassChange], $this->requestedCriteria()->getActions());
    }

    public function testItRejectsAnUnknownAction(): void
    {
        foreach (['add', 'Create', 'MassChange', ['Add', 'Rename']] as $action) {
            $this->assertBadRequest(
                ['action' => $action],
                'The "action" filter must be one of "Add", "Update", "Delete", "Enable", "Disable".',
            );
        }
    }

    #[DataProvider('provideDateBounds')]
    public function testItParsesIso8601DateBounds(string $value, string $expectedUtc): void
    {
        $this->provide(['date' => ['from' => $value, 'to' => $value]]);
        $criteria = $this->requestedCriteria();

        self::assertSame($expectedUtc, $criteria->getDateFrom()?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'));
        self::assertSame($expectedUtc, $criteria->getDateTo()?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideDateBounds(): iterable
    {
        yield 'UTC' => ['2026-11-26T14:55:30Z', '2026-11-26 14:55:30'];

        yield 'minutes only' => ['2026-11-26T14:55Z', '2026-11-26 14:55:00'];

        yield 'offset with colon' => ['2026-11-26T14:55:30+01:00', '2026-11-26 13:55:30'];

        yield 'offset without colon' => ['2026-11-26T14:55:30-0530', '2026-11-26 20:25:30'];

        yield 'fraction dropped' => ['2026-11-26T14:55:30.999Z', '2026-11-26 14:55:30'];
    }

    public function testItReadsADateWithoutOffsetInTheServerTimeZone(): void
    {
        $serverTimeZone = date_default_timezone_get();
        date_default_timezone_set('Europe/Paris');

        try {
            $this->provide(['date' => ['from' => '2026-11-26T14:55']]);
        } finally {
            date_default_timezone_set($serverTimeZone);
        }

        self::assertSame('2026-11-26T14:55:00+01:00', $this->requestedCriteria()->getDateFrom()?->format(\DATE_RFC3339));
    }

    /**
     * @param string|list<string> $value
     */
    #[DataProvider('provideInvalidDates')]
    public function testItRejectsADateThatIsNotAnIso8601DateTime(string|array $value): void
    {
        $this->assertBadRequest(['date' => ['from' => $value]], 'The "date[from]" filter must be an ISO 8601 date-time.');
        $this->assertBadRequest(['date' => ['to' => $value]], 'The "date[to]" filter must be an ISO 8601 date-time.');
    }

    /**
     * @return iterable<string, array{string|list<string>}>
     */
    public static function provideInvalidDates(): iterable
    {
        yield 'date only' => ['2026-11-26'];

        yield 'space separator' => ['2026-11-26 14:55'];

        yield 'impossible day' => ['2026-02-30T10:00'];

        yield 'impossible hour' => ['2026-11-26T25:00'];

        yield 'relative format' => ['yesterday'];

        yield 'offset out of range' => ['2026-11-26T14:55+99:99'];

        yield 'offset beyond 14 hours' => ['2026-11-26T14:55+15:00'];

        yield 'list' => [['2026-11-26T14:55']];
    }

    public function testItIgnoresAnEmptyDateBound(): void
    {
        $this->provide(['date' => ['from' => '', 'to' => '']]);
        self::assertNull($this->requestedCriteria()->getDateFrom());
        self::assertNull($this->requestedCriteria()->getDateTo());

        $this->provide(['date' => ['from' => '', 'to' => '2026-11-26T14:55Z']]);
        self::assertNull($this->requestedCriteria()->getDateFrom());
        self::assertSame('2026-11-26T14:55:00+00:00', $this->requestedCriteria()->getDateTo()?->format(\DATE_RFC3339));
    }

    public function testItRejectsAPlainDateOrSortParameter(): void
    {
        $this->assertBadRequest(['date' => '2026-11-26T14:55'], 'The "date" filter must use the "date[from]=value" or "date[to]=value" format.');
        $this->assertBadRequest(['sort' => 'date'], 'The "sort" parameter must use the "sort[field]=asc|desc" format.');
    }

    public function testItNamesTheActorsAndServiceParentsOfThePage(): void
    {
        $this->seedHost(10, 'srv1');
        $this->hostGroupRepository->hostGroups[20] = new HostGroup(new HostGroupId(20), new HostGroupName('current-group'));
        $this->contactRepository->names[5] = new NotificationContactName('jdoe');
        $this->serviceParentRepository->parents = [
            100 => new ServiceParent(ServiceParentTypeEnum::Host, [10]),
            101 => new ServiceParent(ServiceParentTypeEnum::HostGroup, [20, 21, 22]),
        ];
        // a stored name never shadows the current one
        $this->serviceParentRepository->hostNames = [10 => 'stored-srv1'];
        $this->serviceParentRepository->hostGroupNames = [20 => 'stored-group', 21 => 'deleted-group'];

        $this->repository->add(
            $this->log(1, TargetTypeEnum::Service, 100, 'srv1/cpu', actorId: 5),
            $this->log(2, TargetTypeEnum::Service, 101, 'memory', actorId: 6),
            $this->log(3, TargetTypeEnum::Host, 100, 'srv1/cpu', actorId: null),
        );

        $resources = array_values(iterator_to_array($this->provide([])));

        self::assertEquals(new ActivityLogActorOutput(5, 'jdoe'), $resources[0]->actor);
        self::assertEquals(
            new ActivityLogTargetOutput(100, TargetTypeEnum::Service, 'cpu', new ActivityLogTargetParentOutput(ServiceParentTypeEnum::Host, ['srv1'])),
            $resources[0]->target,
        );
        self::assertEquals(new ActivityLogActorOutput(6), $resources[1]->actor);
        self::assertEquals(
            new ActivityLogTargetOutput(101, TargetTypeEnum::Service, 'memory', new ActivityLogTargetParentOutput(ServiceParentTypeEnum::HostGroup, ['current-group', 'deleted-group'])),
            $resources[1]->target,
        );
        self::assertNull($resources[2]->actor);
        self::assertEquals(new ActivityLogTargetOutput(100, TargetTypeEnum::Host, 'srv1/cpu'), $resources[2]->target);
        self::assertSame([[10]], $this->hostRepository->receivedNameHostIds);
    }

    public function testItReturnsOnePageWithoutTotal(): void
    {
        $this->repository->add(
            $this->log(1, TargetTypeEnum::Host, 1, 'a'),
            $this->log(2, TargetTypeEnum::Host, 2, 'b'),
            $this->log(3, TargetTypeEnum::Host, 3, 'c'),
        );

        $page = $this->provide(['page' => '2', 'itemsPerPage' => '2']);

        self::assertInstanceOf(ActivityLogPartialPaginator::class, $page);
        self::assertSame(2.0, $page->getCurrentPage());
        self::assertSame(2.0, $page->getItemsPerPage());
        self::assertCount(1, $page);
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return iterable<ActivityLogResource>
     */
    private function provide(array $filters): iterable
    {
        $provider = new ListActivityLogsProvider(
            new ActivityLogResourceTransformer(),
            $this->repository,
            $this->serviceParentRepository,
            $this->hostRepository,
            $this->hostGroupRepository,
            $this->contactRepository,
            new ServiceParentResolver(),
            new PaginationResolver(new Pagination(['client_items_per_page' => true]), new FakeOptionRepository(), fallbackItemsPerPage: 30),
        );

        return $provider->provide(new GetCollection(paginationClientItemsPerPage: true), [], ['filters' => $filters]);
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function assertBadRequest(array $filters, string $expectedMessage): void
    {
        try {
            $this->provide($filters);
            self::fail(sprintf('Expected a 400 "%s".', $expectedMessage));
        } catch (BadRequestHttpException $exception) {
            self::assertSame($expectedMessage, $exception->getMessage());
        }
    }

    private function requestedCriteria(): ActivityLogCriteria
    {
        $criteria = $this->repository->requestedCriteria[array_key_last($this->repository->requestedCriteria)] ?? null;
        \assert($criteria instanceof ActivityLogCriteria);

        return $criteria;
    }

    private function log(int $id, TargetTypeEnum $type, int $targetId, string $name, ?int $actorId = 1): ActivityLog
    {
        return new ActivityLog(
            id: new ActivityLogId($id),
            action: ActionEnum::Update,
            actor: $actorId === null ? null : new Actor(new ActorId($actorId)),
            target: new Target(new TargetId($targetId), new TargetName($name), $type),
            performedAt: new \DateTimeImmutable('@1700000000'),
        );
    }

    private function seedHost(int $id, string $name): void
    {
        $this->hostRepository->seed(new Host(
            id: null,
            name: new HostName($name),
            alias: null,
            address: new HostAddress('127.0.0.1'),
            activated: true,
            pollerId: new PollerId(1),
            templateIds: new Collection([], HostTemplateId::class),
            hostGroupIds: new Collection([], HostGroupId::class),
        ), $id);
    }
}
