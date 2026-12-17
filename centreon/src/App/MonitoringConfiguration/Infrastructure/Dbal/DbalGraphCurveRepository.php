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

use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\CurveColorModeEnum;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurve;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveMetricName;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveName;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Exception\GraphCurveNotFoundException;
use App\MonitoringConfiguration\Domain\Repository\Criteria\GraphCurveCriteria;
use App\MonitoringConfiguration\Domain\Repository\GraphCurveRepository;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Infrastructure\Dbal\DbalCriteriaApplierTrait;
use App\Shared\Infrastructure\Dbal\DbalRepository;
use App\Shared\Infrastructure\InMemory\InMemoryPaginator;
use App\Shared\Infrastructure\TransformerInterface;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @phpstan-type RowTypeAlias = array{
 *   compo_id: int|string,
 *   host_id: int|string|null,
 *   service_id: int|string|null,
 *   name: string|null,
 *   ds_name: string|null,
 *   ds_legend: string|null,
 *   ds_color_line_mode: string|null,
 *   ds_color_line: string|null,
 *   ds_filled: string|null,
 *   ds_color_area: string|null,
 *   ds_transparency: string|null,
 *   ds_invert: string|null,
 *   ds_stack: string|null,
 *   ds_order: int|string|null,
 *   ds_min: string|null,
 *   ds_max: string|null,
 *   ds_average: string|null,
 *   ds_minmax_int: string|null,
 *   default_tpl1: string|null,
 *   comment: string|null,
 * }
 */
final readonly class DbalGraphCurveRepository extends DbalRepository implements GraphCurveRepository
{
    use DbalCriteriaApplierTrait;
    public const TABLE_NAME = 'giv_components_template';
    public const COLOR_MODE_MANUAL = '0';
    public const COLOR_MODE_RANDOM = '1';

    /** The columns legacy graphs still read but the API no longer exposes, with the values legacy gives a new curve. */
    private const LEGACY_ONLY_DEFAULTS = [
        'ds_last' => '1',
        'ds_total' => '0',
        'ds_tickness' => 1,
        'ds_hidecurve' => '0',
        'ds_jumpline' => '0',
        'ds_color_area_warn' => null,
        'ds_color_area_crit' => null,
    ];
    private const SELECTED_COLUMNS = [
        'compo_id', 'host_id', 'service_id', 'name', 'ds_name', 'ds_legend', 'ds_color_line_mode', 'ds_color_line',
        'ds_filled', 'ds_color_area', 'ds_transparency', 'ds_invert', 'ds_stack', 'ds_order', 'ds_min', 'ds_max',
        'ds_average', 'ds_minmax_int', 'default_tpl1', 'comment',
    ];

    /**
     * @param TransformerInterface<RowTypeAlias, GraphCurve> $transformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,

        #[Autowire(service: GraphCurveTransformer::class)]
        private TransformerInterface $transformer,
    ) {
    }

    public function getById(GraphCurveId $id): GraphCurve
    {
        $qb = $this->selectCurves();
        $qb->where($qb->expr()->eq('gct.compo_id', $qb->createNamedParameter($id->value, ParameterType::INTEGER)));

        /** @var RowTypeAlias|false $row */
        $row = $qb->executeQuery()->fetchAssociative();
        if ($row === false) {
            throw new GraphCurveNotFoundException(['id' => $id->value], 'Graph curve not found');
        }

        return $this->transformer->transform($row);
    }

    public function findByIds(Collection $ids): Collection
    {
        $idValues = array_values(array_map(static fn (GraphCurveId $id): int => $id->value, $ids->toArray()));
        if ($idValues === []) {
            return new Collection([], GraphCurve::class);
        }

        $qb = $this->selectCurves();
        $qb->where($qb->expr()->in('gct.compo_id', $qb->createNamedParameter($idValues, ArrayParameterType::INTEGER)));

        /** @var list<RowTypeAlias> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        return $this->createCurves($rows);
    }

    public function findAll(GraphCurveCriteria $criteria): \IteratorAggregate&\Countable
    {
        $qb = $this->selectCurves();

        if (($value = $criteria->getNameOrMetricName()) !== null) {
            $pattern = $qb->createNamedParameter($this->containing($value));
            $qb->andWhere($qb->expr()->or(
                $qb->expr()->like('gct.name', $pattern),
                $qb->expr()->like('gct.ds_name', $pattern),
            ));
        }
        if (($name = $criteria->getName()) !== null) {
            $qb->andWhere($qb->expr()->like('gct.name', $qb->createNamedParameter($this->containing($name))));
        }
        if (($metricName = $criteria->getMetricName()) !== null) {
            $qb->andWhere($qb->expr()->like('gct.ds_name', $qb->createNamedParameter($this->containing($metricName))));
        }

        $this->applySort($qb, 'gct', $criteria, 'name');
        // the id makes the page order deterministic between two equal sort keys
        $qb->addOrderBy('gct.compo_id', 'ASC');

        $pagination = $criteria->getPagination();
        if (! $pagination instanceof Pagination) {
            /** @var list<RowTypeAlias> $rows */
            $rows = $qb->executeQuery()->fetchAllAssociative();

            return $this->createCurves($rows);
        }

        $this->applyPagination($qb, $pagination);
        $count = $this->countMatching($qb, 'COUNT(gct.compo_id)');

        /** @var list<RowTypeAlias> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        return new InMemoryPaginator(
            items: $this->createCurves($rows),
            totalItems: $count,
            currentPage: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );
    }

    public function withdrawDefault(): void
    {
        // An UPDATE reads the latest committed rows and locks those it changes: a concurrent change of the default
        // waits for this transaction, then withdraws the default it made.
        $qb = $this->connection->createQueryBuilder();
        $qb->update(self::TABLE_NAME)
            ->set('default_tpl1', $qb->createNamedParameter('0'))
            ->where($qb->expr()->eq('default_tpl1', $qb->createNamedParameter('1')))
            ->executeStatement();
    }

    public function makeDefault(GraphCurveId $id): void
    {
        // The new default and the current ones are locked together, in the order of their ids: two concurrent
        // changes of the default wait for one another instead of each locking a row the other needs. The current
        // default is not withdrawn for a curve deleted in the meantime.
        $lock = $this->connection->createQueryBuilder();
        $lock->select('gct.compo_id')
            ->from(self::TABLE_NAME, 'gct')
            ->where($lock->expr()->or(
                $lock->expr()->eq('gct.compo_id', $lock->createNamedParameter($id->value, ParameterType::INTEGER)),
                $lock->expr()->eq('gct.default_tpl1', $lock->createNamedParameter('1')),
            ))
            ->orderBy('gct.compo_id', 'ASC')
            ->forUpdate();
        /** @var list<int|string> $lockedIds */
        $lockedIds = $lock->executeQuery()->fetchFirstColumn();
        if (! in_array($id->value, array_map(intval(...), $lockedIds), true)) {
            throw new GraphCurveNotFoundException(['id' => $id->value], 'Graph curve not found');
        }

        $qb = $this->connection->createQueryBuilder();
        $isNewDefault = $qb->expr()->eq('compo_id', $qb->createNamedParameter($id->value, ParameterType::INTEGER));
        $qb->update(self::TABLE_NAME)
            ->set('default_tpl1', sprintf("CASE WHEN %s THEN '1' ELSE '0' END", $isNewDefault))
            ->set('ds_legend', sprintf('CASE WHEN %s THEN NULL ELSE ds_legend END', $isNewDefault))
            ->where($qb->expr()->or($isNewDefault, $qb->expr()->eq('default_tpl1', $qb->createNamedParameter('1'))))
            ->executeStatement();
    }

    public function isNameUsed(GraphCurveName $name, ?HostServicePair $service, ?GraphCurveId $excludingId = null): bool
    {
        return $this->isUsedInScope('name', $name->value, $service, $excludingId);
    }

    public function isMetricNameUsed(GraphCurveMetricName $metricName, ?HostServicePair $service, ?GraphCurveId $excludingId = null): bool
    {
        return $this->isUsedInScope('ds_name', $metricName->value, $service, $excludingId);
    }

    public function add(GraphCurve $curve): void
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->insert(self::TABLE_NAME);
        foreach ([...$this->exposedColumns($curve), ...self::LEGACY_ONLY_DEFAULTS] as $column => $value) {
            $qb->setValue($column, $qb->createNamedParameter($value, is_int($value) ? ParameterType::INTEGER : ParameterType::STRING));
        }
        $qb->executeStatement();

        $this->setId($curve, new GraphCurveId((int) $this->connection->lastInsertId()));
    }

    public function addCopy(GraphCurve $copy, GraphCurveId $originalId): void
    {
        $exposedColumns = $this->exposedColumns($copy);
        $legacyOnlyColumns = array_keys(self::LEGACY_ONLY_DEFAULTS);

        // INSERT ... SELECT is beyond the QueryBuilder: the exposed values are bound, the others read from the original.
        $statement = sprintf(
            'INSERT INTO %1$s (%2$s) SELECT %3$s FROM %1$s original WHERE original.compo_id = :original_id',
            self::TABLE_NAME,
            implode(', ', [...array_keys($exposedColumns), ...$legacyOnlyColumns]),
            implode(', ', [
                ...array_map(static fn (string $column): string => ':' . $column, array_keys($exposedColumns)),
                ...array_map(static fn (string $column): string => 'original.' . $column, $legacyOnlyColumns),
            ]),
        );

        $parameters = $exposedColumns + ['original_id' => $originalId->value];
        $types = array_map(
            static fn (mixed $value): ParameterType => is_int($value) ? ParameterType::INTEGER : ParameterType::STRING,
            $parameters,
        );
        $inserted = $this->connection->executeStatement($statement, $parameters, $types);
        if ($inserted === 0) {
            throw new GraphCurveNotFoundException(['id' => $originalId->value], 'Graph curve not found');
        }

        $this->setId($copy, new GraphCurveId((int) $this->connection->lastInsertId()));
    }

    public function update(GraphCurve $curve): void
    {
        $qb = $this->selectCurves();
        $qb->where($qb->expr()->eq('gct.compo_id', $qb->createNamedParameter($curve->id()->value, ParameterType::INTEGER)))
            ->forUpdate();
        /** @var RowTypeAlias|false $row */
        $row = $qb->executeQuery()->fetchAssociative();
        if ($row === false) {
            throw new GraphCurveNotFoundException(['id' => $curve->id()->value], 'Graph curve not found');
        }

        $columns = $this->changedColumns($this->exposedColumns($this->transformer->transform($row)), $this->exposedColumns($curve));
        unset($columns['default_tpl1']);

        $qb = $this->connection->createQueryBuilder();
        $qb->update(self::TABLE_NAME);
        foreach ($columns as $column => $value) {
            $parameter = $qb->createNamedParameter($value, is_int($value) ? ParameterType::INTEGER : ParameterType::STRING);
            $qb->set($column, $column === 'ds_legend' ? sprintf("CASE WHEN default_tpl1 = '1' THEN NULL ELSE %s END", $parameter) : $parameter);
        }
        $qb->where($qb->expr()->eq('compo_id', $qb->createNamedParameter($curve->id()->value, ParameterType::INTEGER)))
            ->executeStatement();
    }

    public function delete(GraphCurve $curve): bool
    {
        $qb = $this->connection->createQueryBuilder();
        $deleted = $qb->delete(self::TABLE_NAME)
            ->where($qb->expr()->eq('compo_id', $qb->createNamedParameter($curve->id()->value, ParameterType::INTEGER)))
            ->andWhere($qb->expr()->or(
                $qb->expr()->isNull('default_tpl1'),
                $qb->expr()->neq('default_tpl1', $qb->createNamedParameter('1')),
            ))
            ->executeStatement();

        return $deleted > 0;
    }

    private function selectCurves(): QueryBuilder
    {
        return $this->connection->createQueryBuilder()
            ->select(...array_map(static fn (string $column): string => 'gct.' . $column, self::SELECTED_COLUMNS))
            ->from(self::TABLE_NAME, 'gct');
    }

    /**
     * @param 'name'|'ds_name' $column
     */
    private function isUsedInScope(string $column, string $value, ?HostServicePair $service, ?GraphCurveId $excludingId): bool
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('1')
            ->from(self::TABLE_NAME, 'gct')
            ->where($qb->expr()->eq('gct.' . $column, $qb->createNamedParameter($value)))
            ->setMaxResults(1);

        if ($service instanceof HostServicePair) {
            $qb->andWhere($qb->expr()->eq('gct.host_id', $qb->createNamedParameter($service->hostId->value, ParameterType::INTEGER)))
                ->andWhere($qb->expr()->eq('gct.service_id', $qb->createNamedParameter($service->serviceId->value, ParameterType::INTEGER)));
        } else {
            $qb->andWhere($qb->expr()->isNull('gct.host_id'))
                ->andWhere($qb->expr()->isNull('gct.service_id'));
        }

        if ($excludingId instanceof GraphCurveId) {
            $qb->andWhere($qb->expr()->neq('gct.compo_id', $qb->createNamedParameter($excludingId->value, ParameterType::INTEGER)));
        }

        return $qb->executeQuery()->fetchOne() !== false;
    }

    /**
     * @return array<string, int|string|null>
     */
    private function exposedColumns(GraphCurve $curve): array
    {
        return [
            'host_id' => $curve->service?->hostId->value,
            'service_id' => $curve->service?->serviceId->value,
            'name' => $curve->name->value,
            'ds_name' => $curve->metricName->value,
            'ds_legend' => $curve->legend?->value,
            'ds_color_line_mode' => $curve->lineColor->mode === CurveColorModeEnum::Random ? self::COLOR_MODE_RANDOM : self::COLOR_MODE_MANUAL,
            'ds_color_line' => $curve->lineColor->color?->value,
            'ds_filled' => $this->flag($curve->isFilled),
            'ds_color_area' => $curve->drawnAreaColor()?->value,
            'ds_transparency' => (string) $curve->transparency->value,
            'ds_invert' => $this->flag($curve->isInverted),
            'ds_stack' => $this->flag($curve->isStacked),
            'ds_order' => $curve->order?->value,
            'ds_min' => $this->flag($curve->legendValues->minimum),
            'ds_max' => $this->flag($curve->legendValues->maximum),
            'ds_average' => $this->flag($curve->legendValues->average),
            'ds_minmax_int' => $this->flag($curve->roundMinMax),
            'default_tpl1' => $this->flag($curve->isDefault),
            'comment' => $curve->comment?->value,
        ];
    }

    /**
     * The columns whose setting changed. A value legacy stored in a form the API cannot express, such as "#FF000080"
     * or "50%", is thus kept as long as the setting it reads as is left as it is. The legend is always written: the
     * default curve keeps none.
     *
     * @param array<string, int|string|null> $stored the columns of the curve as read
     * @param array<string, int|string|null> $updated the columns of the curve to store
     *
     * @return array<string, int|string|null>
     */
    private function changedColumns(array $stored, array $updated): array
    {
        return array_filter(
            $updated,
            static fn (int|string|null $value, string $column): bool => $column === 'ds_legend' || $value !== $stored[$column],
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * @param list<RowTypeAlias> $rows
     *
     * @return Collection<GraphCurve>
     */
    private function createCurves(array $rows): Collection
    {
        return new Collection(
            array_map(fn (array $row): GraphCurve => $this->transformer->transform($row), $rows),
            GraphCurve::class,
        );
    }

    private function flag(bool $value): string
    {
        return $value ? '1' : '0';
    }

    private function containing(string $value): string
    {
        return '%' . addcslashes($value, '%_\\') . '%';
    }
}
