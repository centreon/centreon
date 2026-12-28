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

use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfiguration;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationId;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationName;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationTypeEnum;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationNotFoundException;
use App\MonitoringConfiguration\Domain\Model\AgentConfiguration\AgentConfigurationSummary;
use App\MonitoringConfiguration\Domain\Model\AgentConfiguration\AgentPoller;
use App\MonitoringConfiguration\Domain\Repository\AgentConfigurationRepository;
use App\MonitoringConfiguration\Domain\Repository\Criteria\AgentConfigurationCriteria;
use App\MonitoringConfiguration\Domain\Service\AgentConfigurationScopeResolver;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Infrastructure\Dbal\DbalCriteriaApplierTrait;
use App\Shared\Infrastructure\Dbal\DbalRepository;
use App\Shared\Infrastructure\InMemory\InMemoryPaginator;
use App\Shared\Infrastructure\TransformerInterface;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @phpstan-type RowTypeAlias = array{
 *   ac_id: int,
 *   ac_name: string,
 *   ac_type: string,
 *   ac_connection_mode: string,
 *   ac_configuration: string,
 *   poller_ids?: list<int>,
 * }
 * @phpstan-type SummaryRowTypeAlias = array{
 *   ac_id: int,
 *   ac_name: string,
 *   ac_type: string,
 *   ac_configuration: string,
 *   pollers: list<AgentPoller>,
 * }
 */
final readonly class DbalAgentConfigurationRepository extends DbalRepository implements AgentConfigurationRepository
{
    use DbalCriteriaApplierTrait;
    public const TABLE_NAME = 'agent_configuration';
    public const POLLER_RELATION_TABLE_NAME = 'ac_poller_relation';

    // A remote server is stored as local to itself, like the central.
    private const IS_CENTRAL = "(ns.localhost = '1' AND NOT EXISTS (SELECT 1 FROM remote_servers rs WHERE rs.server_id = ns.id))";

    /**
     * @param TransformerInterface<RowTypeAlias, AgentConfiguration> $agentConfigurationTransformer
     * @param TransformerInterface<SummaryRowTypeAlias, AgentConfigurationSummary> $summaryTransformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,

        #[Autowire(service: AgentConfigurationTransformer::class)]
        private TransformerInterface $agentConfigurationTransformer,

        #[Autowire(service: AgentConfigurationSummaryTransformer::class)]
        private TransformerInterface $summaryTransformer,

        private AgentConfigurationScopeResolver $scopes,
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getByPollerId(PollerId $pollerId): AgentConfiguration
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select(...self::getSelectColumns())
            ->from(self::TABLE_NAME, 'ac')
            ->innerJoin('ac', self::POLLER_RELATION_TABLE_NAME, 'rel', 'rel.ac_id = ac.id')
            ->where('rel.poller_id = :poller_id')
            ->setParameter('poller_id', $pollerId->value);

        /** @var RowTypeAlias|false $row */
        $row = $qb->executeQuery()->fetchAssociative();

        if ($row === false) {
            throw new AgentConfigurationNotFoundException(['poller_id' => $pollerId->value]);
        }

        return $this->createAgentConfiguration($row);
    }

    public function findAll(AgentConfigurationCriteria $criteria): \IteratorAggregate&\Countable
    {
        $scope = $criteria->accessScope($this->scopes->pollers(...), PollerId::class);
        if ($scope->allowsNothing()) {
            return $this->emptyResult($criteria, AgentConfigurationSummary::class);
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->select('ac.id AS ac_id', 'ac.name AS ac_name', 'ac.type AS ac_type', 'ac.configuration AS ac_configuration')
            ->from(self::TABLE_NAME, 'ac')
            ->where($this->linkedToAPoller());
        $this->restrictToScope($qb, $scope);

        if (($name = $criteria->getName()) !== null) {
            $qb->andWhere($qb->expr()->like('ac.name', $qb->createNamedParameter('%' . addcslashes($name, '%_\\') . '%')));
        }

        if ($criteria->getTypes() !== []) {
            $types = array_map(static fn (AgentConfigurationTypeEnum $type): string => $type->value, $criteria->getTypes());
            $qb->andWhere($qb->expr()->in('ac.type', $qb->createNamedParameter($types, ArrayParameterType::STRING)));
        }

        if (($pollerIds = $criteria->getPollerIds()) instanceof Collection) {
            $qb->andWhere($this->linkedToAPoller(
                'rel.poller_id IN (' . $qb->createNamedParameter($this->idValues($pollerIds), ArrayParameterType::INTEGER) . ')',
            ));
        }

        $this->applySort($qb, 'ac', $criteria);
        // the order without a sort, and the tie-breaker that keeps pages deterministic
        $qb->addOrderBy('ac.id');

        $pagination = $criteria->getPagination();
        if (! $pagination instanceof Pagination) {
            return $this->fetchSummaries($qb);
        }

        $this->applyPagination($qb, $pagination);

        return new InMemoryPaginator(
            items: $this->fetchSummaries($qb),
            totalItems: $this->countMatching($qb, 'COUNT(ac.id)'),
            currentPage: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );
    }

    public function findOne(AgentConfigurationId $id, ActingUser $actor): ?AgentConfiguration
    {
        $scope = $this->scopes->pollers($actor);
        if ($scope->allowsNothing()) {
            return null;
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->select(...self::getSelectColumns())
            ->from(self::TABLE_NAME, 'ac')
            ->where($qb->expr()->eq('ac.id', $qb->createNamedParameter($id->value, ParameterType::INTEGER)));
        $this->restrictToScope($qb, $scope);

        /** @var RowTypeAlias|false $row */
        $row = $qb->executeQuery()->fetchAssociative();

        return $row !== false ? $this->createAgentConfiguration($row) : null;
    }

    public function findPollerIds(AgentConfigurationId $id): Collection
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('rel.poller_id')
            ->from(self::POLLER_RELATION_TABLE_NAME, 'rel')
            ->where($qb->expr()->eq('rel.ac_id', $qb->createNamedParameter($id->value, ParameterType::INTEGER)))
            ->orderBy('rel.poller_id');

        return $this->toPollerIds($qb);
    }

    public function lock(Collection $pollerIds, ?AgentConfigurationId $id = null): void
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('id')
            ->from(DbalPollerRepository::TABLE_NAME)
            ->where($qb->expr()->in('id', $qb->createNamedParameter($this->idValues($pollerIds), ArrayParameterType::INTEGER)))
            ->orderBy('id')
            ->forUpdate()
            ->executeQuery();

        if ($id instanceof AgentConfigurationId) {
            $qb = $this->connection->createQueryBuilder();
            $qb->select('id')
                ->from(self::TABLE_NAME)
                ->where($qb->expr()->eq('id', $qb->createNamedParameter($id->value, ParameterType::INTEGER)))
                ->forUpdate()
                ->executeQuery();
        }
    }

    public function isNameUsed(AgentConfigurationName $name, ?AgentConfigurationId $excludingId = null): bool
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('1')
            ->from(self::TABLE_NAME, 'ac')
            ->where($qb->expr()->eq('ac.name', $qb->createNamedParameter($name->value)))
            ->setMaxResults(1);
        if ($excludingId instanceof AgentConfigurationId) {
            $qb->andWhere($qb->expr()->neq('ac.id', $qb->createNamedParameter($excludingId->value, ParameterType::INTEGER)));
        }

        return $qb->executeQuery()->fetchOne() !== false;
    }

    public function findPollers(Collection $ids): Collection
    {
        if (count($ids) === 0) {
            return new Collection([], AgentPoller::class);
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->select('ns.id', 'ns.name', self::IS_CENTRAL . ' AS is_central')
            ->from(DbalPollerRepository::TABLE_NAME, 'ns')
            ->where($qb->expr()->in('ns.id', $qb->createNamedParameter($this->idValues($ids), ArrayParameterType::INTEGER)))
            ->orderBy('ns.name')
            ->addOrderBy('ns.id');

        /** @var list<array{id: int, name: string, is_central: int}> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        return new Collection(array_map($this->createPoller(...), $rows), AgentPoller::class);
    }

    public function findLinkedPollerIds(Collection $among, ?AgentConfigurationId $excludingId = null): Collection
    {
        if (count($among) === 0) {
            return new Collection([], PollerId::class);
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->select('DISTINCT rel.poller_id')
            ->from(self::POLLER_RELATION_TABLE_NAME, 'rel')
            ->where($qb->expr()->in('rel.poller_id', $qb->createNamedParameter($this->idValues($among), ArrayParameterType::INTEGER)))
            ->orderBy('rel.poller_id');
        if ($excludingId instanceof AgentConfigurationId) {
            $qb->andWhere($qb->expr()->neq('rel.ac_id', $qb->createNamedParameter($excludingId->value, ParameterType::INTEGER)));
        }

        return $this->toPollerIds($qb);
    }

    public function add(AgentConfiguration $agentConfiguration): void
    {
        try {
            $this->connection->insert(self::TABLE_NAME, [
                'type' => $agentConfiguration->type->value,
                ...$this->toColumns($agentConfiguration),
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            throw AgentConfigurationAlreadyExistsException::forName($agentConfiguration->name->value, $exception);
        }

        $id = (int) $this->connection->lastInsertId();
        if ($id === 0) {
            throw new \RuntimeException(sprintf('Unable to retrieve last insert ID for "%s".', self::TABLE_NAME));
        }
        $this->setId($agentConfiguration, new AgentConfigurationId($id));

        $this->linkPollers($agentConfiguration->id(), $agentConfiguration->pollerIds);
    }

    public function update(AgentConfiguration $agentConfiguration): void
    {
        $id = $agentConfiguration->id();

        try {
            $this->connection->update(self::TABLE_NAME, $this->toColumns($agentConfiguration), ['id' => $id->value]);
        } catch (UniqueConstraintViolationException $exception) {
            throw AgentConfigurationAlreadyExistsException::forName($agentConfiguration->name->value, $exception);
        }

        // Link by link: deleting them all would also lock the links of the neighbouring configurations.
        $linkedPollerIds = $this->findPollerIds($id);
        foreach ($this->without($linkedPollerIds, $agentConfiguration->pollerIds) as $pollerId) {
            $this->unlinkPoller($agentConfiguration, $pollerId);
        }
        $this->linkPollers($id, $this->without($agentConfiguration->pollerIds, $linkedPollerIds));
    }

    public function unlinkPoller(AgentConfiguration $agentConfiguration, PollerId $pollerId): void
    {
        $this->connection->delete(self::POLLER_RELATION_TABLE_NAME, [
            'ac_id' => $agentConfiguration->id()->value,
            'poller_id' => $pollerId->value,
        ]);
    }

    public function delete(AgentConfiguration $agentConfiguration): void
    {
        // The poller links go with it, by foreign key.
        $this->connection->delete(self::TABLE_NAME, ['id' => $agentConfiguration->id()->value]);
    }

    /**
     * @return array<string>
     */
    public static function getSelectColumns(string $alias = 'ac'): array
    {
        return [
            "{$alias}.id AS ac_id",
            "{$alias}.name AS ac_name",
            "{$alias}.type AS ac_type",
            "{$alias}.connection_mode AS ac_connection_mode",
            "{$alias}.configuration AS ac_configuration",
        ];
    }

    /**
     * Keeps the configurations linked to pollers the scope allows, and to no other.
     *
     * @param AccessScope<PollerId> $scope
     */
    private function restrictToScope(QueryBuilder $qb, AccessScope $scope): void
    {
        if ($scope->isUnrestricted()) {
            return;
        }

        $allowedIds = $qb->createNamedParameter($scope->allowedIdValues(), ArrayParameterType::INTEGER);
        $qb->andWhere($this->linkedToAPoller())
            ->andWhere('NOT ' . $this->linkedToAPoller("rel.poller_id NOT IN ({$allowedIds})"));
    }

    private function linkedToAPoller(string $condition = '1 = 1'): string
    {
        return sprintf('EXISTS (SELECT 1 FROM %s rel WHERE rel.ac_id = ac.id AND %s)', self::POLLER_RELATION_TABLE_NAME, $condition);
    }

    /**
     * @return Collection<AgentConfigurationSummary>
     */
    private function fetchSummaries(QueryBuilder $qb): Collection
    {
        /** @var list<array{ac_id: int, ac_name: string, ac_type: string, ac_configuration: string}> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();
        $pollers = $this->findPollersByConfiguration(array_column($rows, 'ac_id'));

        return new Collection(
            array_map(
                fn (array $row): AgentConfigurationSummary => $this->summaryTransformer->transform([...$row, 'pollers' => $pollers[$row['ac_id']] ?? []]),
                $rows,
            ),
            AgentConfigurationSummary::class,
        );
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, list<AgentPoller>> by configuration id, each list by poller name
     */
    private function findPollersByConfiguration(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->select('rel.ac_id', 'ns.id', 'ns.name', self::IS_CENTRAL . ' AS is_central')
            ->from(self::POLLER_RELATION_TABLE_NAME, 'rel')
            ->innerJoin('rel', DbalPollerRepository::TABLE_NAME, 'ns', 'ns.id = rel.poller_id')
            ->where($qb->expr()->in('rel.ac_id', $qb->createNamedParameter($ids, ArrayParameterType::INTEGER)))
            ->orderBy('ns.name')
            ->addOrderBy('ns.id');

        /** @var list<array{ac_id: int, id: int, name: string, is_central: int}> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        $pollers = [];
        foreach ($rows as $row) {
            $pollers[$row['ac_id']][] = $this->createPoller($row);
        }

        return $pollers;
    }

    /**
     * @param array{id: int, name: string, is_central: int, ...} $row
     */
    private function createPoller(array $row): AgentPoller
    {
        return new AgentPoller(new PollerId($row['id']), $row['name'], (bool) $row['is_central']);
    }

    /**
     * @param RowTypeAlias $row
     */
    private function createAgentConfiguration(array $row): AgentConfiguration
    {
        return $this->agentConfigurationTransformer->transform([
            ...$row,
            'poller_ids' => $this->idValues($this->findPollerIds(new AgentConfigurationId($row['ac_id']))),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function toColumns(AgentConfiguration $agentConfiguration): array
    {
        return [
            'name' => $agentConfiguration->name->value,
            'connection_mode' => $agentConfiguration->connectionMode->value,
            'configuration' => json_encode($agentConfiguration->configuration->getData(), JSON_THROW_ON_ERROR),
        ];
    }

    /**
     * @param Collection<PollerId> $pollerIds
     */
    private function linkPollers(AgentConfigurationId $id, Collection $pollerIds): void
    {
        foreach ($pollerIds as $pollerId) {
            $this->connection->insert(self::POLLER_RELATION_TABLE_NAME, [
                'ac_id' => $id->value,
                'poller_id' => $pollerId->value,
            ]);
        }
    }

    /**
     * @param Collection<PollerId> $ids
     *
     * @return list<int>
     */
    private function idValues(Collection $ids): array
    {
        return array_values(array_map(static fn (PollerId $id): int => $id->value, $ids->toArray()));
    }

    /**
     * @param Collection<PollerId> $ids
     * @param Collection<PollerId> $excludedIds
     *
     * @return Collection<PollerId>
     */
    private function without(Collection $ids, Collection $excludedIds): Collection
    {
        return $this->createPollerIds(array_diff($this->idValues($ids), $this->idValues($excludedIds)));
    }

    /**
     * @return Collection<PollerId>
     */
    private function toPollerIds(QueryBuilder $qb): Collection
    {
        /** @var list<int|string> $ids */
        $ids = $qb->executeQuery()->fetchFirstColumn();

        return $this->createPollerIds($ids);
    }

    /**
     * @param array<int|string> $ids
     *
     * @return Collection<PollerId>
     */
    private function createPollerIds(array $ids): Collection
    {
        return new Collection(array_map(static fn (int|string $id): PollerId => new PollerId((int) $id), array_values($ids)), PollerId::class);
    }
}
