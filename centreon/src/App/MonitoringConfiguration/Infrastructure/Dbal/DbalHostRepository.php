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

namespace App\MonitoringConfiguration\Infrastructure\Dbal;

use App\MonitoringConfiguration\Domain\Aggregate\GeoCoordinates;
use App\MonitoringConfiguration\Domain\Aggregate\Host\Host;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostName;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostState;
use App\MonitoringConfiguration\Domain\Aggregate\HostMacro;
use App\MonitoringConfiguration\Domain\Aggregate\HostMacroId;
use App\MonitoringConfiguration\Domain\Aggregate\HostSeverity\HostSeverityId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaId;
use App\MonitoringConfiguration\Domain\Aggregate\Notifications;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Repository\Criteria\HostCriteria;
use App\MonitoringConfiguration\Domain\Repository\HostRepository;
use App\MonitoringConfiguration\Infrastructure\Service\CommandArgumentsFormatter;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use App\Shared\Infrastructure\Dbal\DbalCriteriaApplierTrait;
use App\Shared\Infrastructure\Dbal\DbalRepository;
use App\Shared\Infrastructure\Dbal\TriStateColumnTrait;
use App\Shared\Infrastructure\InMemory\InMemoryPaginator;
use App\Shared\Infrastructure\TransformerInterface;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @phpstan-type RowTypeAlias = array{
 *   id: int,
 *   name: string,
 *   alias: string|null,
 *   ip_address: string,
 *   is_activated: string,
 *   poller_id: int,
 *   template_ids: string|null,
 *   group_ids: string|null,
 *   icon_id: int|null,
 * }
 * @phpstan-type FindOneRowTypeAlias = array{
 *   id: int,
 *   name: string,
 *   alias: string|null,
 *   ip_address: string,
 *   is_activated: string,
 *   poller_id: int,
 *   template_ids: string|null,
 *   group_ids: string|null,
 *   icon_id: int|null,
 *   snmp_community: string|null,
 *   snmp_version: string|null,
 *   timezone_id: int|string|null,
 *   comment: string|null,
 *   geo_coords: string|null,
 *   note_url: string|null,
 *   note: string|null,
 *   action_url: string|null,
 *   alt_icon: string|null,
 *   check_timeperiod_id: int|string|null,
 *   max_check_attempts: int|string|null,
 *   normal_check_interval: int|string|null,
 *   retry_check_interval: int|string|null,
 *   active_check_enabled: string|null,
 *   passive_check_enabled: string|null,
 *   acknowledgement_timeout: int|string|null,
 *   check_freshness: string|null,
 *   freshness_threshold: int|string|null,
 *   flap_detection_enabled: string|null,
 *   low_flap_threshold: int|string|null,
 *   high_flap_threshold: int|string|null,
 *   event_handler_enabled: string|null,
 *   event_handler_command_id: int|string|null,
 *   event_handler_args: string|null,
 *   check_command_id: int|string|null,
 *   check_command_args: string|null,
 *   notifications_enabled: string|null,
 *   notification_options: string|null,
 *   notification_interval: int|string|null,
 *   notification_period_id: int|string|null,
 *   first_notification_delay: int|string|null,
 *   recovery_notification_delay: int|string|null,
 *   contact_additive_inheritance: int|string|null,
 *   cg_additive_inheritance: int|string|null,
 *   notification_contact_ids: string|null,
 *   notification_contact_group_ids: string|null,
 *   category_ids: string|null,
 *   severity_id: int|string|null,
 *   parent_host_ids: string|null,
 *   child_host_ids: string|null,
 *   macros: list<array{id: int|string, name: string, value: string, is_password: string|int|null}>,
 * }
 *
 * @phpstan-import-type NotificationColumnsTypeAlias from NotificationsTransformer
 */
final readonly class DbalHostRepository extends DbalRepository implements HostRepository
{
    use RemovesEmptiedDependenciesTrait;
    use DbalCriteriaApplierTrait;
    use TriStateColumnTrait;
    public const TABLE_NAME = 'host';

    /**
     * @var array<string, string> host column => named parameter, shared by add() and update()
     */
    private const HOST_COLUMN_PARAMETERS = [
        'host_name' => ':name',
        'host_address' => ':address',
        'host_alias' => ':alias',
        'host_activate' => ':is_activated',
        'host_acknowledgement_timeout' => ':ackTimeout',
        'host_check_freshness' => ':checkFreshness',
        'host_freshness_threshold' => ':freshnessThreshold',
        'host_flap_detection_enabled' => ':flapDetectionEnabled',
        'host_low_flap_threshold' => ':lowFlapThreshold',
        'host_high_flap_threshold' => ':highFlapThreshold',
        'host_event_handler_enabled' => ':eventHandlerEnabled',
        'command_command_id2' => ':eventHandlerCommandId',
        'command_command_id_arg2' => ':eventHandlerArgs',
        'host_snmp_version' => ':snmpVersion',
        'host_snmp_community' => ':snmpCommunity',
        'host_location' => ':timezoneId', // the timezone, despite the legacy column name
        'geo_coords' => ':geoCoords',
        'host_comment' => ':comment',
        'timeperiod_tp_id' => ':checkTimeperiodId',
        'host_max_check_attempts' => ':maxCheckAttempts',
        'host_check_interval' => ':normalCheckInterval',
        'host_retry_check_interval' => ':retryCheckInterval',
        'host_active_checks_enabled' => ':activeCheckEnabled',
        'host_passive_checks_enabled' => ':passiveCheckEnabled',
        'command_command_id' => ':check_command_id',
        'command_command_id_arg1' => ':check_command_args',
        'host_notifications_enabled' => ':notificationsEnabled',
        'host_notification_options' => ':notificationOptions',
        'host_notification_interval' => ':notificationInterval',
        'timeperiod_tp_id2' => ':notificationPeriodId',
        'host_first_notification_delay' => ':firstNotificationDelay',
        'host_recovery_notification_delay' => ':recoveryNotificationDelay',
        'contact_additive_inheritance' => ':contactAdditiveInheritance',
        'cg_additive_inheritance' => ':contactGroupAdditiveInheritance',
    ];

    /**
     * @param TransformerInterface<RowTypeAlias|FindOneRowTypeAlias, Host> $transformer
     * @param TransformerInterface<?Notifications, NotificationColumnsTypeAlias> $notificationsTransformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
        #[Autowire(service: HostTransformer::class)]
        private TransformerInterface $transformer,
        #[Autowire(service: NotificationsTransformer::class)]
        private TransformerInterface $notificationsTransformer,
        private AccessScopeResolver $accessScopes,
    ) {
    }

    public function add(Host $host): void
    {
        // Before any row of the host is written, see lockPoller().
        $this->lockPoller($host->pollerId->value);

        $extendedInformations = $host->extendedInformations;

        $qb = $this->connection->createQueryBuilder();
        $qb->insert(self::TABLE_NAME)
            ->values([...self::HOST_COLUMN_PARAMETERS, 'host_register' => "'1'"]);
        $this->bindHostParameters($qb, $host);
        $qb->executeStatement();

        $hostId = (int) $this->connection->lastInsertId();
        if ($hostId === 0) {
            throw new \RuntimeException(sprintf('Unable to retrieve last insert ID for "%s".', self::TABLE_NAME));
        }

        $this->setId($host, new HostId($hostId));

        // Every host row has a companion row here, even when Extended Informations were left
        // empty: legacy always inserts it (DbWriteHostRepository::addExtendedInformations()), and
        // other parts of the application already assume it exists.
        $this->connection->createQueryBuilder()
            ->insert('extended_host_information')
            ->values([
                'host_host_id' => ':hostId',
                'ehi_notes_url' => ':noteUrl',
                'ehi_notes' => ':note',
                'ehi_action_url' => ':actionUrl',
                'ehi_icon_image' => ':iconId',
                'ehi_icon_image_alt' => ':iconAlternative',
            ])
            ->setParameter('hostId', $hostId)
            ->setParameter('noteUrl', $extendedInformations?->noteUrl)
            ->setParameter('note', $extendedInformations?->note)
            ->setParameter('actionUrl', $extendedInformations?->actionUrl)
            ->setParameter('iconId', $extendedInformations?->iconId?->value)
            ->setParameter('iconAlternative', $extendedInformations?->altIcon)
            ->executeStatement();

        $this->connection->createQueryBuilder()
            ->insert('ns_host_relation')
            ->values(['host_host_id' => ':hostId', 'nagios_server_id' => ':pollerId'])
            ->setParameter('hostId', $hostId)
            ->setParameter('pollerId', $host->pollerId->value)
            ->executeStatement();

        $this->insertRelations($hostId, $host);

        foreach ($host->checkOptions->macros as $macro) {
            $this->insertMacro($hostId, $macro);
        }
    }

    public function findOne(HostId $id, ActingUser $actor): ?Host
    {
        if (! $this->accessScopes->hosts($actor, new Collection([$id], HostId::class))->allows($id)) {
            // Exists but outside the actor's ACL scope, or does not exist at all — both read as
            // "not found" to the caller, so as not to leak existence (see HostRepository::findOne()).
            return null;
        }

        $columns = [
            ...self::getSelectColumns(),
            'h.host_snmp_community AS snmp_community',
            'h.host_snmp_version AS snmp_version',
            'h.host_location AS timezone_id', // the timezone, despite the legacy column name
            'h.host_comment AS comment',
            'h.geo_coords AS geo_coords',
            'ehi.ehi_notes_url AS note_url',
            'ehi.ehi_notes AS note',
            'ehi.ehi_action_url AS action_url',
            'ehi.ehi_icon_image_alt AS alt_icon',
            'h.timeperiod_tp_id AS check_timeperiod_id',
            'h.host_max_check_attempts AS max_check_attempts',
            'h.host_check_interval AS normal_check_interval',
            'h.host_retry_check_interval AS retry_check_interval',
            'h.host_active_checks_enabled AS active_check_enabled',
            'h.host_passive_checks_enabled AS passive_check_enabled',
            'h.host_acknowledgement_timeout AS acknowledgement_timeout',
            'h.host_check_freshness AS check_freshness',
            'h.host_freshness_threshold AS freshness_threshold',
            'h.host_flap_detection_enabled AS flap_detection_enabled',
            'h.host_low_flap_threshold AS low_flap_threshold',
            'h.host_high_flap_threshold AS high_flap_threshold',
            'h.host_event_handler_enabled AS event_handler_enabled',
            'h.command_command_id2 AS event_handler_command_id',
            'h.command_command_id_arg2 AS event_handler_args',
            'h.command_command_id AS check_command_id',
            'h.command_command_id_arg1 AS check_command_args',
            'h.host_notifications_enabled AS notifications_enabled',
            'h.host_notification_options AS notification_options',
            'h.host_notification_interval AS notification_interval',
            'h.timeperiod_tp_id2 AS notification_period_id',
            'h.host_first_notification_delay AS first_notification_delay',
            'h.host_recovery_notification_delay AS recovery_notification_delay',
            'h.contact_additive_inheritance AS contact_additive_inheritance',
            'h.cg_additive_inheritance AS cg_additive_inheritance',
            '(SELECT GROUP_CONCAT(chr.contact_id)
                FROM contact_host_relation chr
                WHERE chr.host_host_id = h.host_id) AS notification_contact_ids',
            '(SELECT GROUP_CONCAT(cghr.contactgroup_cg_id)
                FROM contactgroup_host_relation cghr
                WHERE cghr.host_host_id = h.host_id) AS notification_contact_group_ids',
            // Categories and severity share `hostcategories_relation`, told apart only by whether
            // the referenced `hostcategories.level` is set (see Host::$categoryIds docblock).
            '(SELECT GROUP_CONCAT(hcr.hostcategories_hc_id)
                FROM hostcategories_relation hcr
                INNER JOIN hostcategories hc ON hc.hc_id = hcr.hostcategories_hc_id
                WHERE hcr.host_host_id = h.host_id AND hc.level IS NULL) AS category_ids',
            // A host holds a single severity; legacy may have left several, of which the lowest level
            // (then the lowest id) is read, as the legacy form and the host templates do.
            '(SELECT hcr.hostcategories_hc_id
                FROM hostcategories_relation hcr
                INNER JOIN hostcategories hc ON hc.hc_id = hcr.hostcategories_hc_id
                WHERE hcr.host_host_id = h.host_id AND hc.level IS NOT NULL
                ORDER BY hc.level ASC, hc.hc_id ASC
                LIMIT 1) AS severity_id',
            '(SELECT GROUP_CONCAT(hhr.host_parent_hp_id)
                FROM host_hostparent_relation hhr
                WHERE hhr.host_host_id = h.host_id) AS parent_host_ids',
            '(SELECT GROUP_CONCAT(hhr.host_host_id)
                FROM host_hostparent_relation hhr
                WHERE hhr.host_parent_hp_id = h.host_id) AS child_host_ids',
        ];

        $qb = $this->connection->createQueryBuilder();
        $qb->select(...$columns)
            ->from(self::TABLE_NAME, 'h')
            ->leftJoin('h', 'ns_host_relation', 'nsr', 'nsr.host_host_id = h.host_id')
            ->innerJoin('nsr', 'nagios_server', 'ns', 'ns.id = nsr.nagios_server_id')
            ->leftJoin('h', 'hostgroup_relation', 'hgr', 'hgr.host_host_id = h.host_id')
            ->leftJoin('h', 'extended_host_information', 'ehi', 'ehi.host_host_id = h.host_id')
            ->where($qb->expr()->eq('h.host_id', $qb->createNamedParameter($id->value, ParameterType::INTEGER)))
            ->andWhere("h.host_register = '1'")
            ->groupBy('h.host_id', 'nsr.nagios_server_id', 'ehi.ehi_icon_image');

        $row = $qb->executeQuery()->fetchAssociative();
        if ($row === false) {
            return null;
        }

        $row['macros'] = $this->findMacroRows($id->value);

        /** @var FindOneRowTypeAlias $row */
        return $this->transformer->transform($row);
    }

    public function findState(HostId $id, ActingUser $actor): ?HostState
    {
        if (! $this->accessScopes->hosts($actor, new Collection([$id], HostId::class))->allows($id)) {
            return null;
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->select(
            'h.host_activate',
            // A host has one poller; the lowest id is read should legacy data link it to several.
            '(SELECT MIN(nsr.nagios_server_id) FROM ns_host_relation nsr WHERE nsr.host_host_id = h.host_id) AS poller_id',
        )
            ->from(self::TABLE_NAME, 'h')
            ->where($qb->expr()->eq('h.host_id', $qb->createNamedParameter($id->value, ParameterType::INTEGER)))
            ->andWhere("h.host_register = '1'");

        /** @var array{host_activate: string|null, poller_id: int|string|null}|false $row */
        $row = $qb->executeQuery()->fetchAssociative();
        if ($row === false) {
            return null;
        }

        return new HostState(
            activated: $row['host_activate'] === '1',
            pollerId: $row['poller_id'] !== null ? new PollerId((int) $row['poller_id']) : null,
        );
    }

    public function findMacros(HostId $id): Collection
    {
        return new Collection(
            array_map(HostTransformer::createMacro(...), $this->findMacroRows($id->value)),
            HostMacro::class,
        );
    }

    public function hasExtraSeverities(HostId $id, ?HostSeverityId $kept): bool
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('1')
            ->from('hostcategories_relation', 'hcr')
            ->innerJoin('hcr', 'hostcategories', 'hc', 'hc.hc_id = hcr.hostcategories_hc_id')
            ->where($qb->expr()->eq('hcr.host_host_id', $qb->createNamedParameter($id->value, ParameterType::INTEGER)))
            ->andWhere('hc.level IS NOT NULL')
            ->setMaxResults(1);
        if ($kept instanceof HostSeverityId) {
            $qb->andWhere($qb->expr()->neq('hcr.hostcategories_hc_id', $qb->createNamedParameter($kept->value, ParameterType::INTEGER)));
        }

        return $qb->executeQuery()->fetchOne() !== false;
    }

    public function remove(Host $host): void
    {
        $hostId = $host->id()->value;
        $parentDependencyIds = $this->findDependencyIds('dependency_hostParent_relation', 'host_host_id', $hostId);
        $childDependencyIds = $this->findDependencyIds('dependency_hostChild_relation', 'host_host_id', $hostId);

        $qb = $this->connection->createQueryBuilder();
        $qb->delete(self::TABLE_NAME)
            ->where($qb->expr()->eq('host_id', $qb->createNamedParameter($hostId, ParameterType::INTEGER)))
            ->executeStatement();

        $this->deleteDependenciesWithoutMember('dependency_hostParent_relation', $parentDependencyIds);
        $this->deleteDependenciesWithoutMember('dependency_hostChild_relation', $childDependencyIds);
    }

    public function updateActivationStatus(HostId $id, bool $activated): void
    {
        // host_register = '1' mirrors findOne so a template is never toggled; contract on the interface.
        $this->connection->createQueryBuilder()
            ->update(self::TABLE_NAME)
            ->set('host_activate', ':activated')
            ->where('host_id = :id')
            ->andWhere("host_register = '1'")
            ->setParameter('activated', $activated ? '1' : '0')
            ->setParameter('id', $id->value, ParameterType::INTEGER)
            ->executeStatement();
    }

    public function update(Host $host): void
    {
        $hostId = $host->id()->value;
        if (! $this->isRegisteredHost($hostId)) {
            return;
        }

        // Concurrent updates of hosts also deadlock on the relation tables: each one clears then rewrites its
        // relations (a DELETE then an INSERT, which take gap locks that the other insert then waits for).
        // Locking the poller row first (see lockPoller()) makes the updates of the hosts of one poller run one
        // after the other. A move to another poller still flags the previous poller without having locked it.
        $this->lockPoller($host->pollerId->value);

        $qb = $this->connection->createQueryBuilder();
        $qb->update(self::TABLE_NAME);
        foreach (self::HOST_COLUMN_PARAMETERS as $column => $parameter) {
            $qb->set($column, $parameter);
        }
        $qb->where('host_id = :id')
            ->setParameter('id', $hostId, ParameterType::INTEGER);
        $this->bindHostParameters($qb, $host);

        $qb->executeStatement();

        $this->updateExtendedInformations($host);

        $this->connection->createQueryBuilder()
            ->update('ns_host_relation')
            ->set('nagios_server_id', ':pollerId')
            ->where('host_host_id = :hostId')
            ->setParameter('pollerId', $host->pollerId->value, ParameterType::INTEGER)
            ->setParameter('hostId', $hostId, ParameterType::INTEGER)
            ->executeStatement();

        $this->replaceSeverity($hostId, $host->severityId);
    }

    public function replaceRelationsAndMacros(Host $host): void
    {
        $hostId = $host->id()->value;
        if (! $this->isRegisteredHost($hostId)) {
            return;
        }

        // See lockPoller(): the poller lock comes before any row of this host is touched.
        $this->lockPoller($host->pollerId->value);

        // Every relation is replaced wholesale: clear this host's rows, then re-insert them from
        // $host, exactly as add() writes them for a new host. Macros are written in place instead
        // (see saveMacros()).
        $this->clearRelations($hostId);
        $this->insertRelations($hostId, $host);
        $this->saveMacros($hostId, $host->checkOptions->macros);
    }

    public function replaceMacros(Host $host): void
    {
        $hostId = $host->id()->value;
        if (! $this->isRegisteredHost($hostId)) {
            return;
        }

        $this->saveMacros($hostId, $host->checkOptions->macros);
    }

    /**
     * No unique index backs `host_name` at the DB level (verified against the live schema) —
     * legacy has the same gap, this is a pre-existing, accepted race window, not something
     * introduced here. This is the only safeguard against a duplicate name.
     */
    public function isNameUsedByHostOrTemplate(HostName $name, ?HostId $excludingHostId = null): bool
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('1')
            ->from(self::TABLE_NAME)
            ->where($qb->expr()->eq('host_name', $qb->createNamedParameter($name->value)))
            ->setMaxResults(1);

        if ($excludingHostId instanceof HostId) {
            $qb->andWhere($qb->expr()->neq('host_id', $qb->createNamedParameter($excludingHostId->value, ParameterType::INTEGER)));
        }

        return (bool) $qb->executeQuery()->fetchOne();
    }

    public function findAll(HostCriteria $criteria): \IteratorAggregate&\Countable
    {
        $scope = $criteria->accessScope($this->accessScopes->hosts(...), HostId::class);
        if ($scope->allowsNothing()) {
            return $this->emptyResult($criteria, Host::class);
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->select(...self::getSelectColumns())
            ->from(self::TABLE_NAME, 'h')
            ->leftJoin('h', 'ns_host_relation', 'nsr', 'nsr.host_host_id = h.host_id')
            ->innerJoin('nsr', 'nagios_server', 'ns', 'ns.id = nsr.nagios_server_id')
            ->leftJoin('h', 'hostgroup_relation', 'hgr', 'hgr.host_host_id = h.host_id')
            ->leftJoin('h', 'extended_host_information', 'ehi', 'ehi.host_host_id = h.host_id')
            ->andWhere("h.host_register = '1'")
            ->groupBy('h.host_id', 'nsr.nagios_server_id', 'ehi.ehi_icon_image');

        if (! $scope->isUnrestricted()) {
            $qb->andWhere($qb->expr()->in(
                'h.host_id',
                $qb->createNamedParameter($scope->allowedIdValues(), ArrayParameterType::INTEGER)
            ));
        }

        $this->filterByHostCriteria($qb, $criteria);
        $this->applySort($qb, 'h', $criteria);
        // last sort key: alias and address are not unique, and pagination must stay deterministic
        $qb->addOrderBy('h.host_id');

        $pagination = $criteria->getPagination();
        if (! $pagination instanceof \App\Shared\Domain\Repository\Pagination) {
            /** @var array<RowTypeAlias> $rows */
            $rows = $qb->executeQuery()->fetchAllAssociative();

            return new Collection(array_map($this->createHost(...), $rows), Host::class);
        }

        $this->paginate($qb, $criteria);

        // total across all pages: countMatching clones $qb, strips its sort/pagination
        // and resets its GROUP BY (needed here to collapse the host-group join),
        // so the count is unaffected by the pagination applied above.
        $count = $this->countMatching($qb, 'COUNT(DISTINCT h.host_id)');

        /** @var array<RowTypeAlias> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        return new InMemoryPaginator(
            items: new Collection(array_map($this->createHost(...), $rows), Host::class),
            totalItems: $count,
            currentPage: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );
    }

    /**
     * @return array<string>
     */
    public static function getSelectColumns(string $alias = 'h'): array
    {
        return [
            "{$alias}.host_id AS id",
            "{$alias}.host_name AS name",
            "{$alias}.host_alias AS alias",
            "{$alias}.host_address AS ip_address",
            "{$alias}.host_activate AS is_activated",
            'nsr.nagios_server_id AS poller_id',
            // A correlated subquery, not a GROUP_CONCAT over the join, because the position in
            // this list is the inheritance order the aggregate promises.
            "(SELECT GROUP_CONCAT(htr.host_tpl_id ORDER BY htr.`order`)
                FROM host_template_relation htr
                WHERE htr.host_host_id = {$alias}.host_id) AS template_ids",
            'GROUP_CONCAT(DISTINCT hgr.hostgroup_hg_id) AS group_ids',
            'ehi.ehi_icon_image AS icon_id',
        ];
    }

    public function findNamesByIds(Collection $ids): Collection
    {
        $idValues = array_map(static fn (HostId $id): int => $id->value, $ids->toArray());

        if ($idValues === []) {
            return new Collection([], HostName::class);
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->select('host_id', 'host_name')
            ->from(self::TABLE_NAME)
            ->where("host_register = '1'")
            ->andWhere($qb->expr()->in('host_id', $qb->createNamedParameter($idValues, ArrayParameterType::INTEGER)));

        /** @var list<array{host_id: int|string, host_name: string}> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        // `host_name` is nullable; a nameless row reads as "not found".
        $names = [];
        foreach ($rows as $row) {
            if (($name = (string) $row['host_name']) !== '') {
                $names[(int) $row['host_id']] = new HostName($name);
            }
        }

        return new Collection($names, HostName::class);
    }

    public function findStoredNamesByIds(Collection $ids): array
    {
        $idValues = array_values(array_map(static fn (HostId $id): int => $id->value, $ids->toArray()));
        if ($idValues === []) {
            return [];
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->select('host_id', 'host_name')
            ->from(self::TABLE_NAME)
            ->where("host_register = '1'")
            ->andWhere("host_name IS NOT NULL AND host_name != ''")
            ->andWhere($qb->expr()->in('host_id', $qb->createNamedParameter($idValues, ArrayParameterType::INTEGER)));

        /** @var list<array{host_id: int|string, host_name: string}> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        $names = [];
        foreach ($rows as $row) {
            $names[(int) $row['host_id']] = $row['host_name'];
        }

        return $names;
    }

    public function findExistingIds(Collection $ids): array
    {
        $idValues = array_values(array_map(static fn (HostId $id): int => $id->value, $ids->toArray()));
        if ($idValues === []) {
            return [];
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->select('host_id')
            ->from(self::TABLE_NAME)
            ->where("host_register = '1'")
            ->andWhere($qb->expr()->in('host_id', $qb->createNamedParameter($idValues, ArrayParameterType::INTEGER)));

        /** @var list<int|string> $existingIds */
        $existingIds = $qb->executeQuery()->fetchFirstColumn();

        return array_map(intval(...), $existingIds);
    }

    public function findIconIdsByIds(Collection $ids): Collection
    {
        $idValues = array_values(array_map(static fn (HostId $id): int => $id->value, $ids->toArray()));
        if ($idValues === []) {
            return new Collection([], MediaId::class);
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->select('ehi.host_host_id', 'ehi.ehi_icon_image')
            ->from('extended_host_information', 'ehi')
            ->innerJoin('ehi', self::TABLE_NAME, 'h', "h.host_id = ehi.host_host_id AND h.host_register = '1'")
            ->where($qb->expr()->in('ehi.host_host_id', $qb->createNamedParameter($idValues, ArrayParameterType::INTEGER)))
            ->andWhere('ehi.ehi_icon_image IS NOT NULL');

        /** @var list<array{host_host_id: int|string, ehi_icon_image: int|string}> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        $iconIds = [];
        foreach ($rows as $row) {
            $iconIds[(int) $row['host_host_id']] = new MediaId((int) $row['ehi_icon_image']);
        }

        return new Collection($iconIds, MediaId::class);
    }

    public function findAncestorIds(Collection $ids, ?HostId $excludingHostId = null): Collection
    {
        $idValues = array_map(static fn (HostId $id): int => $id->value, $ids->toArray());
        if ($idValues === []) {
            return new Collection([], HostId::class);
        }

        $params = ['ids' => $idValues];
        $types = ['ids' => ArrayParameterType::INTEGER];

        // On an update, the edited host's own parent/child edges are about to be replaced, so they
        // must not contribute phantom ancestors: drop from the traversal every relation row on
        // either side of it. A genuine new cycle passes through the edited host via its new edges,
        // never through this middle path, so excluding it here cannot hide one.
        $excludeClause = '';
        if ($excludingHostId instanceof HostId) {
            $excludeClause = ' AND hhr.host_host_id <> :excludeId AND hhr.host_parent_hp_id <> :excludeId';
            $params['excludeId'] = $excludingHostId->value;
            $types['excludeId'] = ParameterType::INTEGER;
        }

        // UNION, not UNION ALL: a loop already in the data cannot hang the query.
        $sql = <<<SQL
            WITH RECURSIVE ancestors (host_id) AS (
                SELECT h.host_id
                FROM host h
                WHERE h.host_id IN (:ids)
                UNION
                SELECT hhr.host_parent_hp_id
                FROM host_hostparent_relation hhr
                INNER JOIN ancestors a ON a.host_id = hhr.host_host_id
                WHERE hhr.host_parent_hp_id IS NOT NULL{$excludeClause}
            )
            SELECT host_id FROM ancestors
            SQL;

        /** @var list<array{host_id: int|string}> $rows */
        $rows = $this->connection->executeQuery(
            $sql,
            $params,
            $types,
        )->fetchAllAssociative();

        return new Collection(
            array_map(static fn (array $row): HostId => new HostId((int) $row['host_id']), $rows),
            HostId::class,
        );
    }

    public function countAll(): int
    {
        /** @var int|string $count */
        $count = $this->connection->createQueryBuilder()
            ->select('COUNT(*)')
            ->from(self::TABLE_NAME)
            ->where("host_register = '1'")
            ->executeQuery()
            ->fetchOne();

        return (int) $count;
    }

    /**
     * Full replace of a host's relations, complementing {@see update()}, which writes its own fields and
     * its poller. Every relation table (host groups, categories and severity, templates, parents and
     * children, contacts and contact groups) is cleared and written again from $host. The macros are
     * not touched. A silent no-op on an unknown id or a host template.
     */
    public function replaceRelations(Host $host): void
    {
        $hostId = $host->id()->value;
        if (! $this->isRegisteredHost($hostId)) {
            return;
        }

        // See lockPoller(): the poller lock comes before any row of this host is touched.
        $this->lockPoller($host->pollerId->value);

        $this->clearRelations($hostId);
        $this->insertRelations($hostId, $host);
    }

    /**
     * Takes the exclusive lock of a poller row, before any row of a host of that poller is written.
     *
     * Writing a host takes a shared lock on its poller row, through the foreign key of `ns_host_relation`
     * (the `host` table has none). The poller is flagged for a configuration reload later in the same
     * transaction, which needs that row exclusively. Two concurrent writes on one poller would each hold the
     * shared lock while waiting for the exclusive one: a deadlock. Locking first makes the second write wait
     * for the first instead. Hosts of different pollers are not serialized with each other.
     */
    private function lockPoller(int $pollerId): void
    {
        $this->connection->executeQuery(
            'SELECT id FROM nagios_server WHERE id = :poller_id FOR UPDATE',
            ['poller_id' => $pollerId],
            ['poller_id' => ParameterType::INTEGER],
        );
    }

    /**
     * The severity is the one row of `hostcategories_relation` pointing to a `hostcategories` row with a
     * level: the categories, which have none, are left alone.
     */
    private function replaceSeverity(int $hostId, ?HostSeverityId $severityId): void
    {
        $this->connection->createQueryBuilder()
            ->delete('hostcategories_relation')
            ->where('host_host_id = :hostId')
            ->andWhere('hostcategories_hc_id IN (SELECT hc_id FROM hostcategories WHERE level IS NOT NULL)')
            ->setParameter('hostId', $hostId, ParameterType::INTEGER)
            ->executeStatement();

        if ($severityId instanceof HostSeverityId) {
            $this->linkToHostCategory($hostId, $severityId->value);
        }
    }

    /**
     * The relations add(), replaceRelations() and replaceRelationsAndMacros() write: everything but
     * the poller (a column-like relation written by add()/update()) and the macros.
     */
    private function insertRelations(int $hostId, Host $host): void
    {
        $notifications = $host->notifications;

        foreach ($host->hostGroupIds as $hostGroupId) {
            $this->connection->createQueryBuilder()
                ->insert('hostgroup_relation')
                ->values(['hostgroup_hg_id' => ':groupId', 'host_host_id' => ':hostId'])
                ->setParameter('groupId', $hostGroupId->value)
                ->setParameter('hostId', $hostId)
                ->executeStatement();
        }

        // Categories and the severity share this table, told apart only by `hostcategories.level`.
        foreach ($host->categoryIds as $categoryId) {
            $this->linkToHostCategory($hostId, $categoryId->value);
        }

        if ($host->severityId instanceof HostSeverityId) {
            $this->linkToHostCategory($hostId, $host->severityId->value);
        }

        // Contiguous, unlike AddHost, which leaves gaps from the array_unique() keys.
        $order = 0;
        foreach ($host->templateIds as $templateId) {
            $this->connection->createQueryBuilder()
                ->insert('host_template_relation')
                ->values(['host_tpl_id' => ':templateId', 'host_host_id' => ':hostId', '`order`' => ':order'])
                ->setParameter('templateId', $templateId->value)
                ->setParameter('hostId', $hostId)
                ->setParameter('order', $order++)
                ->executeStatement();
        }

        foreach ($host->parentHostIds as $parentHostId) {
            $this->insertParentRelation(parentId: $parentHostId->value, childId: $hostId);
        }

        foreach ($host->childHostIds as $childHostId) {
            $this->insertParentRelation(parentId: $hostId, childId: $childHostId->value);
        }

        if ($notifications instanceof Notifications) {
            foreach ($notifications->contactIds as $contactId) {
                $this->connection->createQueryBuilder()
                    ->insert('contact_host_relation')
                    ->values(['contact_id' => ':contactId', 'host_host_id' => ':hostId'])
                    ->setParameter('contactId', $contactId->value)
                    ->setParameter('hostId', $hostId)
                    ->executeStatement();
            }

            foreach ($notifications->contactGroupIds as $contactGroupId) {
                $this->connection->createQueryBuilder()
                    ->insert('contactgroup_host_relation')
                    ->values(['contactgroup_cg_id' => ':contactGroupId', 'host_host_id' => ':hostId'])
                    ->setParameter('contactGroupId', $contactGroupId->value)
                    ->setParameter('hostId', $hostId)
                    ->executeStatement();
            }
        }
    }

    /**
     * Removes every relation row insertRelations() writes for this host, so they can be re-inserted
     * from scratch (full-replace semantics). Parents and children both live in
     * host_hostparent_relation, on either side of the id.
     */
    private function clearRelations(int $hostId): void
    {
        foreach (['hostgroup_relation', 'hostcategories_relation', 'host_template_relation', 'contact_host_relation', 'contactgroup_host_relation'] as $table) {
            $this->connection->createQueryBuilder()
                ->delete($table)
                ->where('host_host_id = :hostId')
                ->setParameter('hostId', $hostId, ParameterType::INTEGER)
                ->executeStatement();
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->delete('host_hostparent_relation')
            ->where($qb->expr()->or('host_host_id = :hostId', 'host_parent_hp_id = :hostId'))
            ->setParameter('hostId', $hostId, ParameterType::INTEGER)
            ->executeStatement();
    }

    /**
     * Writes the host's direct macros in place, so a macro keeps its id (a client addresses it by id
     * on the next write) and the columns this layer does not handle (description, order) survive:
     * a macro the host already stores is updated, any other one is inserted, and a stored macro no
     * longer listed is deleted.
     *
     * Only the host's own rows are ever updated or deleted: an id is matched against the rows stored
     * for this host, and every statement is scoped to it. Templates keep their macros in the same
     * table, so an id taken from an inherited macro must never reach another row: a macro carrying
     * an id this host does not store is inserted as a new row of the host instead.
     *
     * @param array<int, HostMacro> $macros
     */
    private function saveMacros(int $hostId, array $macros): void
    {
        $storedIds = array_map(
            static fn (array $row): int => (int) $row['id'],
            $this->findMacroRows($hostId),
        );

        $keptIds = [];
        foreach ($macros as $macro) {
            if ($macro->id instanceof HostMacroId && in_array($macro->id->value, $storedIds, true)) {
                $this->updateMacro($hostId, $macro->id->value, $macro);
                $keptIds[] = $macro->id->value;

                continue;
            }

            $this->insertMacro($hostId, $macro);
        }

        $removedIds = array_values(array_diff($storedIds, $keptIds));
        if ($removedIds === []) {
            return;
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->delete('on_demand_macro_host')
            ->where($qb->expr()->eq('host_host_id', $qb->createNamedParameter($hostId, ParameterType::INTEGER)))
            ->andWhere($qb->expr()->in('host_macro_id', $qb->createNamedParameter($removedIds, ArrayParameterType::INTEGER)))
            ->executeStatement();
    }

    private function insertMacro(int $hostId, HostMacro $macro): void
    {
        $this->connection->createQueryBuilder()
            ->insert('on_demand_macro_host')
            ->values([
                'host_macro_name' => ':macroName',
                'host_macro_value' => ':macroValue',
                'is_password' => ':isPassword',
                'host_host_id' => ':hostId',
            ])
            ->setParameter('macroName', $macro->name->toStorageName())
            ->setParameter('macroValue', $macro->value)
            // Legacy stores 1 for a password macro and NULL otherwise, never 0.
            ->setParameter('isPassword', $macro->isPassword ? 1 : null)
            ->setParameter('hostId', $hostId, ParameterType::INTEGER)
            ->executeStatement();
    }

    private function updateMacro(int $hostId, int $macroId, HostMacro $macro): void
    {
        $this->connection->createQueryBuilder()
            ->update('on_demand_macro_host')
            ->set('host_macro_name', ':macroName')
            ->set('host_macro_value', ':macroValue')
            ->set('is_password', ':isPassword')
            ->where('host_macro_id = :macroId')
            ->andWhere('host_host_id = :hostId')
            ->setParameter('macroName', $macro->name->toStorageName())
            ->setParameter('macroValue', $macro->value)
            // Legacy stores 1 for a password macro and NULL otherwise, never 0.
            ->setParameter('isPassword', $macro->isPassword ? 1 : null)
            ->setParameter('macroId', $macroId, ParameterType::INTEGER)
            ->setParameter('hostId', $hostId, ParameterType::INTEGER)
            ->executeStatement();
    }

    private function updateExtendedInformations(Host $host): void
    {
        $extendedInformations = $host->extendedInformations;

        // `host_host_id` is unique: the row is created for a host that lacks it, updated otherwise.
        // Raw SQL because the query builder has no ON DUPLICATE KEY.
        $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO extended_host_information
                    (host_host_id, ehi_notes_url, ehi_notes, ehi_action_url, ehi_icon_image, ehi_icon_image_alt)
                VALUES (:hostId, :noteUrl, :note, :actionUrl, :iconId, :iconAlternative)
                ON DUPLICATE KEY UPDATE
                    ehi_notes_url = VALUES(ehi_notes_url),
                    ehi_notes = VALUES(ehi_notes),
                    ehi_action_url = VALUES(ehi_action_url),
                    ehi_icon_image = VALUES(ehi_icon_image),
                    ehi_icon_image_alt = VALUES(ehi_icon_image_alt)
                SQL,
            [
                'hostId' => $host->id()->value,
                'noteUrl' => $extendedInformations?->noteUrl,
                'note' => $extendedInformations?->note,
                'actionUrl' => $extendedInformations?->actionUrl,
                'iconId' => $extendedInformations?->iconId?->value,
                'iconAlternative' => $extendedInformations?->altIcon,
            ],
            ['hostId' => ParameterType::INTEGER, 'iconId' => ParameterType::INTEGER],
        );
    }

    private function bindHostParameters(QueryBuilder $qb, Host $host): void
    {
        $dataProcessing = $host->dataProcessing;
        $extendedInformations = $host->extendedInformations;
        $schedulingOptions = $host->schedulingOptions;
        // The transformer owns every legacy storage format of the block, including what an absent
        // one writes: the Default tri-state, false flags, and NULL everywhere else.
        $notificationColumns = $this->notificationsTransformer->transform($host->notifications);
        $qb
            ->setParameter('name', $host->name->value)
            ->setParameter('address', $host->address->value)
            // NULL where legacy stores '': config generation skips both identically.
            ->setParameter('alias', $host->alias?->value)
            ->setParameter('is_activated', $host->activated ? '1' : '0')
            ->setParameter('ackTimeout', $dataProcessing->acknowledgmentTimeout, ParameterType::INTEGER)
            ->setParameter('checkFreshness', $this->triStateToColumn($dataProcessing->checkFreshness))
            ->setParameter('freshnessThreshold', $dataProcessing->freshnessThreshold, ParameterType::INTEGER)
            ->setParameter('flapDetectionEnabled', $this->triStateToColumn($dataProcessing->flapDetectionEnabled))
            ->setParameter('lowFlapThreshold', $dataProcessing->lowFlapThreshold, ParameterType::INTEGER)
            ->setParameter('highFlapThreshold', $dataProcessing->highFlapThreshold, ParameterType::INTEGER)
            ->setParameter('eventHandlerEnabled', $this->triStateToColumn($dataProcessing->eventHandlerEnabled))
            ->setParameter('eventHandlerCommandId', $dataProcessing->eventHandlerCommandId?->value, ParameterType::INTEGER)
            ->setParameter('eventHandlerArgs', CommandArgumentsFormatter::format($dataProcessing->eventHandlerArgs))
            ->setParameter('snmpVersion', $host->snmpVersion?->value)
            ->setParameter('snmpCommunity', $host->snmpCommunity?->value)
            ->setParameter('timezoneId', $host->timezoneId?->value)
            ->setParameter('geoCoords', $extendedInformations?->geoCoordinates instanceof GeoCoordinates ? (string) $extendedInformations->geoCoordinates : null)
            ->setParameter('comment', $extendedInformations?->comment)
            ->setParameter('checkTimeperiodId', $schedulingOptions->checkTimeperiodId?->value, ParameterType::INTEGER)
            ->setParameter('maxCheckAttempts', $schedulingOptions->maxCheckAttempts, ParameterType::INTEGER)
            ->setParameter('normalCheckInterval', $schedulingOptions->normalCheckInterval, ParameterType::INTEGER)
            ->setParameter('retryCheckInterval', $schedulingOptions->retryCheckInterval, ParameterType::INTEGER)
            ->setParameter('activeCheckEnabled', $this->triStateToColumn($schedulingOptions->activeCheckEnabled))
            ->setParameter('passiveCheckEnabled', $this->triStateToColumn($schedulingOptions->passiveCheckEnabled))
            ->setParameter('check_command_id', $host->checkOptions->checkCommandId?->value, ParameterType::INTEGER)
            ->setParameter('check_command_args', CommandArgumentsFormatter::format($host->checkOptions->args))
            ->setParameter('notificationsEnabled', $notificationColumns['notificationsEnabled'])
            ->setParameter('notificationOptions', $notificationColumns['notificationOptions'])
            ->setParameter('notificationInterval', $notificationColumns['notificationInterval'], ParameterType::INTEGER)
            ->setParameter('notificationPeriodId', $notificationColumns['notificationPeriodId'], ParameterType::INTEGER)
            ->setParameter('firstNotificationDelay', $notificationColumns['firstNotificationDelay'], ParameterType::INTEGER)
            ->setParameter('recoveryNotificationDelay', $notificationColumns['recoveryNotificationDelay'], ParameterType::INTEGER)
            ->setParameter('contactAdditiveInheritance', $notificationColumns['contactAdditiveInheritance'], ParameterType::BOOLEAN)
            ->setParameter('contactGroupAdditiveInheritance', $notificationColumns['contactGroupAdditiveInheritance'], ParameterType::BOOLEAN);
    }

    private function isRegisteredHost(int $hostId): bool
    {
        $qb = $this->connection->createQueryBuilder();

        return $qb->select('1')
            ->from(self::TABLE_NAME)
            ->where($qb->expr()->eq('host_id', $qb->createNamedParameter($hostId, ParameterType::INTEGER)))
            ->andWhere("host_register = '1'")
            ->executeQuery()
            ->fetchOne() !== false;
    }

    /**
     * @return list<array{id: int|string, name: string, value: string, is_password: string|int|null}>
     */
    private function findMacroRows(int $hostId): array
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('host_macro_id AS id', 'host_macro_name AS name', 'host_macro_value AS value', 'is_password')
            ->from('on_demand_macro_host')
            ->where($qb->expr()->eq('host_host_id', $qb->createNamedParameter($hostId, ParameterType::INTEGER)))
            ->orderBy('host_macro_id');

        /** @var list<array{id: int|string, name: string, value: string, is_password: string|int|null}> */
        return $qb->executeQuery()->fetchAllAssociative();
    }

    private function filterByHostCriteria(QueryBuilder $qb, HostCriteria $criteria): void
    {
        if (($name = $criteria->getName()) !== null) {
            $qb->andWhere($qb->expr()->like('h.host_name', $qb->createNamedParameter('%' . $name . '%')));
        }

        if (($templateId = $criteria->getTemplateId()) !== null) {
            $qb->andWhere(sprintf(
                'EXISTS (
                    SELECT 1 FROM host_template_relation htplf
                    WHERE htplf.host_host_id = h.host_id AND htplf.host_tpl_id = %s
                )',
                $qb->createNamedParameter($templateId, ParameterType::INTEGER)
            ));
        }

        if (($groupId = $criteria->getGroupId()) !== null) {
            $qb->andWhere(sprintf(
                'EXISTS (
                    SELECT 1 FROM hostgroup_relation hgrf
                    WHERE hgrf.host_host_id = h.host_id AND hgrf.hostgroup_hg_id = %s
                )',
                $qb->createNamedParameter($groupId, ParameterType::INTEGER)
            ));
        }

        if (($pollerId = $criteria->getPollerId()) !== null) {
            $qb->andWhere($qb->expr()->eq('nsr.nagios_server_id', $qb->createNamedParameter($pollerId, ParameterType::INTEGER)));
        }

        if (($activated = $criteria->getActivated()) !== null) {
            $qb->andWhere($qb->expr()->eq('h.host_activate', $qb->createNamedParameter($activated ? '1' : '0')));
        }
    }

    private function paginate(QueryBuilder $qb, HostCriteria $criteria): void
    {
        $pagination = $criteria->getPagination();
        if (! $pagination instanceof \App\Shared\Domain\Repository\Pagination) {
            return;
        }

        $qb->setFirstResult($pagination->getOffset())
            ->setMaxResults($pagination->itemsPerPage);
    }

    /**
     * @param RowTypeAlias $row
     */
    private function createHost(array $row): Host
    {
        return $this->transformer->transform($row);
    }

    private function linkToHostCategory(int $hostId, int $hostCategoryId): void
    {
        $this->connection->createQueryBuilder()
            ->insert('hostcategories_relation')
            ->values(['hostcategories_hc_id' => ':categoryId', 'host_host_id' => ':hostId'])
            ->setParameter('categoryId', $hostCategoryId)
            ->setParameter('hostId', $hostId)
            ->executeStatement();
    }

    private function insertParentRelation(int $parentId, int $childId): void
    {
        $this->connection->createQueryBuilder()
            ->insert('host_hostparent_relation')
            ->values(['host_parent_hp_id' => ':parentId', 'host_host_id' => ':childId'])
            ->setParameter('parentId', $parentId)
            ->setParameter('childId', $childId)
            ->executeStatement();
    }
}
