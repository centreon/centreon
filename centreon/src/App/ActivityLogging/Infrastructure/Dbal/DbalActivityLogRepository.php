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

namespace App\ActivityLogging\Infrastructure\Dbal;

use App\ActivityLogging\Domain\Aggregate\ActionEnum;
use App\ActivityLogging\Domain\Aggregate\ActivityLog;
use App\ActivityLogging\Domain\Aggregate\ActivityLogId;
use App\ActivityLogging\Domain\Aggregate\ActorId;
use App\ActivityLogging\Domain\Aggregate\TargetId;
use App\ActivityLogging\Domain\Aggregate\TargetTypeEnum;
use App\ActivityLogging\Domain\Repository\ActivityLogRepository;
use App\ActivityLogging\Domain\Repository\Criteria\ActivityLogCriteria;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\SortDirectionEnum;
use App\Shared\Infrastructure\Dbal\DbalCriteriaApplierTrait;
use App\Shared\Infrastructure\Dbal\DbalRepository;
use App\Shared\Infrastructure\TransformerInterface;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @phpstan-type LogRowTypeAlias = array{action_log_id: int, action_log_date: int, object_id: int, object_name: string, object_type: string, action_type: string, log_contact_id: int|null}
 * @phpstan-type LogWithDetailsTypeAlias = array{row: LogRowTypeAlias, details: array<string, string>}
 * @phpstan-type RowTypeAlias = array{action_log_id: int, action_log_date: int, object_id: int, object_name: string, object_type: string, action_type: string, log_contact_id: int|null, field_name: string|null, field_value: string|null}
 */
final readonly class DbalActivityLogRepository extends DbalRepository implements ActivityLogRepository
{
    use DbalCriteriaApplierTrait;

    // every token a writer stores, legacy ones included: a type may have several, host and service templates have none of their own
    public const STORED_TARGET_TYPES = [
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
    public const ACTION_VALUE_MAP = [
        ActionEnum::Add->value => 'a',
        ActionEnum::Update->value => 'c',
        ActionEnum::Delete->value => 'd',
        ActionEnum::Enable->value => 'enable',
        ActionEnum::Disable->value => 'disable',
        ActionEnum::MassChange->value => 'mc',
    ];
    private const TABLE_NAME = 'log_action';
    private const DETAIL_TABLE_NAME = 'log_action_modification';

    // log_action_modification.field_value is a TEXT column: 65,535 bytes at most.
    private const MAX_FIELD_VALUE_BYTES = 65535;
    private const TARGET_TYPE_VALUE_MAP = [
        TargetTypeEnum::AccessGroup->value => 'access group',
        TargetTypeEnum::ActionAccess->value => 'action access',
        TargetTypeEnum::Command->value => 'command',
        TargetTypeEnum::Host->value => 'host',
        // host templates share the host object type
        TargetTypeEnum::HostTemplate->value => 'host',
        TargetTypeEnum::MenuAccess->value => 'menu access',
        TargetTypeEnum::Poller->value => 'poller',
        TargetTypeEnum::ResourceAccess->value => 'resource access',
        TargetTypeEnum::Service->value => 'service',
        TargetTypeEnum::ServiceCategory->value => 'servicecategories',
        TargetTypeEnum::ServiceGroup->value => 'servicegroup',
    ];

    /**
     * @param TransformerInterface<LogWithDetailsTypeAlias, ActivityLog> $transformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.realtime_connection')]
        private Connection $connection,
        #[Autowire(service: ActivityLogTransformer::class)]
        private TransformerInterface $transformer,
    ) {
    }

    /**
     * The stored tokens of these target types, every token when no type is given.
     *
     * @return list<string>
     */
    public static function storedTargetTypes(TargetTypeEnum ...$types): array
    {
        return array_keys(array_filter(
            self::STORED_TARGET_TYPES,
            static fn (TargetTypeEnum $type): bool => $types === [] || in_array($type, $types, true),
        ));
    }

    /**
     * The stored tokens of these actions, every token when no action is given.
     *
     * @return list<string>
     */
    public static function storedActions(ActionEnum ...$actions): array
    {
        $tokens = [];
        foreach ($actions === [] ? ActionEnum::cases() : $actions as $action) {
            $tokens[] = self::ACTION_VALUE_MAP[$action->value];
        }

        return $tokens;
    }

    public function find(ActivityLogId $id): ?ActivityLog
    {
        $qb = $this->connection->createQueryBuilder();

        $qb->select('l.action_log_id', 'l.action_log_date', 'l.object_id', 'l.object_name', 'l.object_type', 'l.action_type', 'l.log_contact_id', 'd.field_name', 'd.field_value')
            ->from(self::TABLE_NAME, 'l')
            ->leftJoin('l', self::DETAIL_TABLE_NAME, 'd', 'l.action_log_id = d.action_log_id');
        $this->filterByCriteria($qb, ActivityLogCriteria::unscoped());
        $qb->andWhere($qb->expr()->eq('l.action_log_id', $qb->createNamedParameter($id->value)))
            ->orderBy('d.modification_id');

        /** @var list<RowTypeAlias> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        return $this->createActivityLogs($rows)->toArray()[0] ?? null;
    }

    public function findHistory(ActivityLog $log): Collection
    {
        $performedAt = $log->performedAt->getTimestamp();
        $qb = $this->connection->createQueryBuilder();
        $qb->select('l.action_log_id', 'l.action_log_date', 'l.object_id', 'l.object_name', 'l.object_type', 'l.action_type', 'l.log_contact_id', 'd.field_name', 'd.field_value')
            ->from(self::TABLE_NAME, 'l')
            ->leftJoin('l', self::DETAIL_TABLE_NAME, 'd', 'l.action_log_id = d.action_log_id');
        $this->filterByCriteria($qb, ActivityLogCriteria::unscoped()->withTargetTypes($log->target->type)->withTargetId($log->target->id));
        $qb->andWhere($qb->expr()->or(
            $qb->expr()->lt('l.action_log_date', $qb->createNamedParameter($performedAt)),
            $qb->expr()->and(
                $qb->expr()->eq('l.action_log_date', $qb->createNamedParameter($performedAt)),
                $qb->expr()->lte('l.action_log_id', $qb->createNamedParameter($log->id()->value)),
            ),
        ))
            ->orderBy('l.action_log_date')
            ->addOrderBy('l.action_log_id')
            ->addOrderBy('d.modification_id');

        /** @var list<RowTypeAlias> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        return $this->createActivityLogs($rows);
    }

    public function findAll(ActivityLogCriteria $criteria): Collection
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('l.action_log_id', 'l.action_log_date', 'l.object_id', 'l.object_name', 'l.object_type', 'l.action_type', 'l.log_contact_id')
            ->from(self::TABLE_NAME, 'l');

        $this->filterByCriteria($qb, $criteria);

        $direction = ($criteria->getSort()['date'] ?? SortDirectionEnum::DESC) === SortDirectionEnum::ASC ? 'ASC' : 'DESC';
        $qb->orderBy('l.action_log_date', $direction)
            ->addOrderBy('l.action_log_id', $direction);

        $pagination = $criteria->getPagination();
        if ($pagination instanceof Pagination) {
            $this->applyPagination($qb, $pagination);
        }

        $activityLogs = [];
        /** @var LogRowTypeAlias $row */
        foreach ($qb->executeQuery()->iterateAssociative() as $row) {
            $activityLogs[] = $this->transformer->transform(['row' => $row, 'details' => []]);
        }

        return new Collection($activityLogs, ActivityLog::class);
    }

    public function findActorIds(): Collection
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('DISTINCT l.log_contact_id')
            ->from(self::TABLE_NAME, 'l');

        $this->filterByCriteria($qb, ActivityLogCriteria::unscoped());
        // a change made by the system is stored without a contact, as NULL or 0 depending on the writer
        $qb->andWhere('l.log_contact_id > 0');

        $actorIds = [];
        /** @var int $contactId */
        foreach ($qb->executeQuery()->iterateColumn() as $contactId) {
            $actorIds[] = new ActorId((int) $contactId);
        }

        return new Collection($actorIds, ActorId::class);
    }

    public function count(): int
    {
        $qb = $this->connection->createQueryBuilder();

        $qb->select('count(1)')
            ->from(self::TABLE_NAME)
            ->setMaxResults(1);

        /** @var int|false $count */
        $count = $qb->executeQuery()->fetchOne();

        return $count ?: 0;
    }

    public function add(ActivityLog ...$activityLogs): void
    {
        if ($activityLogs === []) {
            return;
        }

        $columns = [
            'action_log_date',
            'object_id',
            'object_name',
            'object_type',
            'action_type',
            'log_contact_id',
        ];

        $values = [];
        $parameters = [];
        $placeHolders = '(' . implode(',', array_fill(0, count($columns), '?')) . ')';

        foreach ($activityLogs as $activityLog) {
            $values[] = $placeHolders;
            $parameters = [
                ...$parameters,
                $activityLog->performedAt->getTimestamp(),
                $activityLog->target->id->value,
                $activityLog->target->name->value,
                self::TARGET_TYPE_VALUE_MAP[$activityLog->target->type->value],
                self::ACTION_VALUE_MAP[$activityLog->action->value],
                $activityLog->actor?->id->value,
            ];
        }

        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES %s',
            self::TABLE_NAME,
            implode(', ', $columns),
            implode(', ', $values)
        );

        $this->connection->executeStatement($sql, $parameters);

        // the lastInsertId() returns the first inserted id in case of multiple inserts
        $firstInsertedId = (int) $this->connection->lastInsertId();

        if ($firstInsertedId === 0) {
            throw new \RuntimeException(sprintf('Unable to retrieve last insert ID for "%s".', self::TABLE_NAME));
        }

        foreach ($activityLogs as $key => $activityLog) {
            $this->setId($activityLog, new ActivityLogId($firstInsertedId + (int) $key));
        }

        $detailsToInsert = [];
        foreach ($activityLogs as $activityLog) {
            foreach ($activityLog->details as $name => $value) {
                $detailsToInsert[] = [
                    'action_log_id' => $activityLog->id()->value,
                    'field_name' => $name,
                    'field_value' => $value,
                ];
            }
        }

        $this->addDetails($detailsToInsert);
    }

    /**
     * @param array<array{
     *     action_log_id: int,
     *     field_name: string,
     *     field_value: string}> $detailsToInsert
     */
    private function addDetails(array $detailsToInsert): void
    {
        if ($detailsToInsert === []) {
            return;
        }

        $detailColumns = ['action_log_id', 'field_name', 'field_value'];
        $placeHolders = '(' . implode(',', array_fill(0, count($detailColumns), '?')) . ')';
        $detailValues = [];
        $detailParameters = [];

        foreach ($detailsToInsert as $detail) {
            $detailValues[] = $placeHolders;
            $detailParameters = [
                ...$detailParameters,
                $detail['action_log_id'],
                $detail['field_name'],
                // A value too long for the column is cut rather than refused: in strict mode the insert would fail,
                // and with it the change being logged (a host or a service whose macro names add up to more than the column holds).
                // Cut on a character boundary, so a multibyte character is never split.
                mb_strcut($detail['field_value'], 0, self::MAX_FIELD_VALUE_BYTES, 'UTF-8'),
            ];
        }

        $detailSql = sprintf(
            'INSERT INTO %s (%s) VALUES %s',
            self::DETAIL_TABLE_NAME,
            implode(', ', $detailColumns),
            implode(', ', $detailValues)
        );

        $this->connection->executeStatement($detailSql, $detailParameters);
    }

    /**
     * The base filters keep the logs of an identified target, with a known type and a known action.
     */
    private function filterByCriteria(QueryBuilder $qb, ActivityLogCriteria $criteria): void
    {
        $qb->where('l.object_id <> 0')
            ->andWhere($qb->expr()->in(
                'l.object_type',
                $qb->createNamedParameter(self::storedTargetTypes(...$criteria->getTargetTypes()), ArrayParameterType::STRING),
            ))
            ->andWhere($qb->expr()->in(
                'l.action_type',
                $qb->createNamedParameter(self::storedActions(...$criteria->getActions()), ArrayParameterType::STRING),
            ));

        if (($name = $criteria->getName()) !== null) {
            $qb->andWhere($qb->expr()->like('l.object_name', $qb->createNamedParameter('%' . addcslashes($name, '%_\\') . '%')));
        }

        if (($actorIds = $criteria->getActorIds()) !== []) {
            $qb->andWhere($qb->expr()->in(
                'l.log_contact_id',
                $qb->createNamedParameter(array_map(static fn (ActorId $id): int => $id->value, $actorIds), ArrayParameterType::INTEGER),
            ));
        }

        if (($targetId = $criteria->getTargetId()) instanceof TargetId) {
            $qb->andWhere($qb->expr()->eq('l.object_id', $qb->createNamedParameter($targetId->value)));
        }

        if (($dateFrom = $criteria->getDateFrom()) instanceof \DateTimeImmutable) {
            $qb->andWhere($qb->expr()->gte('l.action_log_date', $qb->createNamedParameter($dateFrom->getTimestamp())));
        }

        if (($dateTo = $criteria->getDateTo()) instanceof \DateTimeImmutable) {
            $qb->andWhere($qb->expr()->lte('l.action_log_date', $qb->createNamedParameter($dateTo->getTimestamp())));
        }
    }

    /**
     * One log per action_log_id, in the order of the rows, each with its detail rows.
     *
     * @param list<RowTypeAlias> $rows
     *
     * @return Collection<ActivityLog>
     */
    private function createActivityLogs(array $rows): Collection
    {
        $logRows = [];
        $details = [];
        foreach ($rows as $row) {
            $logRows[$row['action_log_id']] ??= $row;
            $details[$row['action_log_id']] ??= [];
            if ($row['field_name'] !== null && $row['field_value'] !== null) {
                $details[$row['action_log_id']][$row['field_name']] = $row['field_value'];
            }
        }

        $activityLogs = [];
        foreach ($logRows as $id => $row) {
            $activityLogs[] = $this->transformer->transform(['row' => $row, 'details' => $details[$id]]);
        }

        return new Collection($activityLogs, ActivityLog::class);
    }
}
