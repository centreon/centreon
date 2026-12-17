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

use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplate;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateName;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateUsage;
use App\MonitoringConfiguration\Domain\Exception\GraphTemplateNotFoundException;
use App\MonitoringConfiguration\Domain\Repository\Criteria\GraphTemplateCriteria;
use App\MonitoringConfiguration\Domain\Repository\GraphTemplateRepository;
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
use Webmozart\Assert\Assert;

/**
 * @phpstan-type RowTypeAlias = array{
 *   graph_id: int|string,
 *   name: string,
 *   base: int|string|null,
 *   lower_limit: float|string|null,
 *   default_tpl1: string|null,
 *   comment: string|null,
 * }
 */
final readonly class DbalGraphTemplateRepository extends DbalRepository implements GraphTemplateRepository
{
    use DbalCriteriaApplierTrait;
    public const TABLE_NAME = 'giv_graphs_template';

    /**
     * The columns the API does not expose, with the values of the installed templates (except the vertical label,
     * which takes the template name): the legacy graphs read them.
     */
    private const NOT_EXPOSED_DEFAULTS = [
        'width' => 550,
        'height' => 140,
        'upper_limit' => null,
        'size_to_max' => 0,
        'stacked' => null,
        'split_component' => '0',
        'scaled' => '1',
    ];

    /** The columns a copy takes from its original. */
    private const COPIED_COLUMNS = [
        'vertical_label', 'width', 'height', 'base', 'lower_limit', 'upper_limit', 'size_to_max', 'stacked',
        'split_component', 'scaled', 'comment',
    ];

    /** The tables whose `graph_id` column names a template, counted as its usage. */
    private const USAGE_TABLES = [
        'services' => ['extended_service_information', 'service_service_id'],
        'metaServices' => ['meta_service', 'meta_id'],
        'commands' => ['command', 'command_id'],
    ];

    /**
     * @param TransformerInterface<RowTypeAlias, GraphTemplate> $transformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,

        #[Autowire(service: GraphTemplateTransformer::class)]
        private TransformerInterface $transformer,
    ) {
    }

    public function findAll(?GraphTemplateCriteria $criteria = null): \IteratorAggregate&\Countable
    {
        $qb = $this->selectTemplates();

        if (($name = $criteria?->getName()) !== null) {
            $qb->andWhere($this->nameContains($qb, $name));
        }
        if (($search = $criteria?->getSearch()) !== null) {
            $qb->andWhere($this->nameContains($qb, $search));
        }

        if ($criteria instanceof GraphTemplateCriteria) {
            $this->applySort($qb, 'g', $criteria);
        }
        // the selector order, and what makes the page order deterministic between two equal sort keys
        $qb->addOrderBy('g.graph_id', 'ASC');

        $pagination = $criteria?->getPagination();
        if (! $pagination instanceof Pagination) {
            /** @var list<RowTypeAlias> $rows */
            $rows = $qb->executeQuery()->fetchAllAssociative();

            return $this->createGraphTemplates($rows);
        }

        $this->applyPagination($qb, $pagination);

        // total across all pages: countMatching clones $qb and strips its sort/pagination
        $count = $this->countMatching($qb, 'COUNT(g.graph_id)');

        /** @var list<RowTypeAlias> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        return new InMemoryPaginator(
            items: $this->createGraphTemplates($rows),
            totalItems: $count,
            currentPage: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );
    }

    public function findNamesByIds(Collection $ids): Collection
    {
        $idValues = $this->idValues($ids);
        if ($idValues === []) {
            return new Collection([], GraphTemplateName::class);
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->select('g.graph_id', 'g.name')
            ->from(self::TABLE_NAME, 'g')
            ->where($qb->expr()->in('g.graph_id', $qb->createNamedParameter($idValues, ArrayParameterType::INTEGER)));

        /** @var list<array{graph_id: int|string, name: string|null}> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        // `name` is nullable; a nameless row reads as "not found".
        $names = [];
        foreach ($rows as $row) {
            if (($name = (string) $row['name']) !== '') {
                $names[(int) $row['graph_id']] = new GraphTemplateName(GraphTemplateTransformer::decode($name));
            }
        }

        return new Collection($names, GraphTemplateName::class);
    }

    public function getById(GraphTemplateId $id): GraphTemplate
    {
        $qb = $this->selectTemplates();
        $qb->andWhere($qb->expr()->eq('g.graph_id', $qb->createNamedParameter($id->value, ParameterType::INTEGER)));

        /** @var RowTypeAlias|false $row */
        $row = $qb->executeQuery()->fetchAssociative();
        if ($row === false) {
            throw new GraphTemplateNotFoundException($id->value);
        }

        return $this->transformer->transform($row);
    }

    public function findByIds(Collection $ids): Collection
    {
        $idValues = $this->idValues($ids);
        if ($idValues === []) {
            return new Collection([], GraphTemplate::class);
        }

        $qb = $this->selectTemplates();
        $qb->andWhere($qb->expr()->in('g.graph_id', $qb->createNamedParameter($idValues, ArrayParameterType::INTEGER)));

        /** @var list<RowTypeAlias> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        return $this->createGraphTemplates($rows);
    }

    public function findUsages(Collection $ids): Collection
    {
        $idValues = $this->idValues($ids);
        $counts = array_fill_keys($idValues, array_fill_keys(array_keys(self::USAGE_TABLES), 0));

        if ($idValues !== []) {
            foreach (self::USAGE_TABLES as $usage => [$table, $objectIdColumn]) {
                $qb = $this->connection->createQueryBuilder();
                $qb->select('u.graph_id', "COUNT(DISTINCT u.{$objectIdColumn}) AS total")
                    ->from($table, 'u')
                    ->where($qb->expr()->in('u.graph_id', $qb->createNamedParameter($idValues, ArrayParameterType::INTEGER)))
                    ->groupBy('u.graph_id');

                /** @var list<array{graph_id: int|string, total: int|string}> $rows */
                $rows = $qb->executeQuery()->fetchAllAssociative();
                foreach ($rows as $row) {
                    $counts[(int) $row['graph_id']][$usage] = (int) $row['total'];
                }
            }
        }

        return new Collection(
            array_map(
                static fn (array $count): GraphTemplateUsage => new GraphTemplateUsage(
                    services: $count['services'],
                    metaServices: $count['metaServices'],
                    commands: $count['commands'],
                ),
                $counts,
            ),
            GraphTemplateUsage::class,
        );
    }

    public function isNameUsed(GraphTemplateName $name, ?GraphTemplateId $excludingId = null): bool
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('1')
            ->from(self::TABLE_NAME, 'g')
            ->where($qb->expr()->in('g.name', $qb->createNamedParameter($this->storedForms($name->value), ArrayParameterType::STRING)))
            ->setMaxResults(1);

        if ($excludingId instanceof GraphTemplateId) {
            $qb->andWhere($qb->expr()->neq('g.graph_id', $qb->createNamedParameter($excludingId->value, ParameterType::INTEGER)));
        }

        return $qb->executeQuery()->fetchOne() !== false;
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

    public function makeDefault(GraphTemplateId $id): void
    {
        // Locked first, so that the current default is not withdrawn for a template deleted in the meantime.
        $lock = $this->connection->createQueryBuilder();
        $lock->select('g.graph_id')
            ->from(self::TABLE_NAME, 'g')
            ->where($lock->expr()->eq('g.graph_id', $lock->createNamedParameter($id->value, ParameterType::INTEGER)))
            ->forUpdate();
        if ($lock->executeQuery()->fetchOne() === false) {
            throw new GraphTemplateNotFoundException($id->value);
        }

        // A single UPDATE, which waits for a concurrent change of the default, then withdraws the default it made.
        $qb = $this->connection->createQueryBuilder();
        $isNewDefault = $qb->expr()->eq('graph_id', $qb->createNamedParameter($id->value, ParameterType::INTEGER));
        $qb->update(self::TABLE_NAME)
            ->set('default_tpl1', sprintf("CASE WHEN %s THEN '1' ELSE '0' END", $isNewDefault))
            ->where($qb->expr()->or($isNewDefault, $qb->expr()->eq('default_tpl1', $qb->createNamedParameter('1'))))
            ->executeStatement();
    }

    public function add(GraphTemplate $template): void
    {
        $this->assertWritableName($template->name);

        $qb = $this->connection->createQueryBuilder();
        $qb->insert(self::TABLE_NAME);

        $columns = [...$this->exposedColumns($template), 'vertical_label' => $template->name->value, ...self::NOT_EXPOSED_DEFAULTS];
        foreach ($columns as $column => $value) {
            $qb->setValue($column, $qb->createNamedParameter($value, $this->parameterType($value)));
        }
        $qb->executeStatement();

        $this->setId($template, new GraphTemplateId((int) $this->connection->lastInsertId()));
    }

    public function addCopy(GraphTemplate $copy, GraphTemplateId $originalId): void
    {
        $this->assertWritableName($copy->name);

        // INSERT ... SELECT is beyond the QueryBuilder: the name and the default flag are bound, the rest is read
        // from the original.
        $statement = sprintf(
            'INSERT INTO %1$s (name, default_tpl1, %2$s) SELECT :name, :is_default, %3$s FROM %1$s original WHERE original.graph_id = :original_id',
            self::TABLE_NAME,
            implode(', ', self::COPIED_COLUMNS),
            implode(', ', array_map(static fn (string $column): string => 'original.' . $column, self::COPIED_COLUMNS)),
        );

        $inserted = $this->connection->executeStatement(
            $statement,
            ['name' => $copy->name->value, 'is_default' => $this->flag($copy->isDefault), 'original_id' => $originalId->value],
            ['name' => ParameterType::STRING, 'is_default' => ParameterType::STRING, 'original_id' => ParameterType::INTEGER],
        );
        if ($inserted === 0) {
            throw new GraphTemplateNotFoundException($originalId->value);
        }

        $this->setId($copy, new GraphTemplateId((int) $this->connection->lastInsertId()));
    }

    public function update(GraphTemplate $template, GraphTemplate $original): void
    {
        // only what changed: a value left as read stays as legacy stored it, HTML-encoded or not
        $read = $this->exposedColumns($original);
        $columns = array_filter(
            $this->exposedColumns($template),
            static fn (float|int|string|null $value, string $column): bool => $column !== 'default_tpl1' && $value !== $read[$column],
            ARRAY_FILTER_USE_BOTH,
        );
        if ($columns === []) {
            return;
        }
        if (array_key_exists('name', $columns)) {
            $this->assertWritableName($template->name);
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->update(self::TABLE_NAME);
        foreach ($columns as $column => $value) {
            $qb->set($column, $qb->createNamedParameter($value, $this->parameterType($value)));
        }
        $qb->where($qb->expr()->eq('graph_id', $qb->createNamedParameter($template->id()->value, ParameterType::INTEGER)))
            ->executeStatement();
    }

    public function delete(GraphTemplate $template): bool
    {
        $id = $template->id()->value;

        $qb = $this->connection->createQueryBuilder();
        $deleted = $qb->delete(self::TABLE_NAME)
            ->where($qb->expr()->eq('graph_id', $qb->createNamedParameter($id, ParameterType::INTEGER)))
            ->andWhere($qb->expr()->or(
                $qb->expr()->isNull('default_tpl1'),
                $qb->expr()->neq('default_tpl1', $qb->createNamedParameter('1')),
            ))
            ->executeStatement();
        if ($deleted === 0) {
            return false;
        }

        // The services and meta services fall back to the default template through their foreign key, the commands
        // have none.
        $qb = $this->connection->createQueryBuilder();
        $qb->update('command')
            ->set('graph_id', 'NULL')
            ->where($qb->expr()->eq('graph_id', $qb->createNamedParameter($id, ParameterType::INTEGER)))
            ->executeStatement();

        return true;
    }

    /**
     * Leaves out the rows without a name: one malformed row must not fail a whole listing.
     */
    private function selectTemplates(): QueryBuilder
    {
        return $this->connection->createQueryBuilder()
            ->select('g.graph_id', 'g.name', 'g.base', 'g.lower_limit', 'g.default_tpl1', 'g.comment')
            ->from(self::TABLE_NAME, 'g')
            ->where("g.name IS NOT NULL AND g.name != ''");
    }

    /**
     * @return array<string, float|int|string|null>
     */
    private function exposedColumns(GraphTemplate $template): array
    {
        return [
            'name' => $template->name->value,
            'base' => $template->base->value,
            'lower_limit' => $template->minimumValue,
            'default_tpl1' => $this->flag($template->isDefault),
            'comment' => $template->comment?->value,
        ];
    }

    /**
     * Refuses a name the legacy pages could not print as it is, as a last resort: the API refuses it in a name it
     * writes, but a name legacy stored HTML-encoded may hold one once decoded.
     */
    private function assertWritableName(GraphTemplateName $name): void
    {
        Assert::false($name->hasForbiddenCharacters(), 'A graph template name must not contain "<", ">" nor control characters.');
    }

    /**
     * The forms a name may be stored in: as it is, or HTML-encoded by legacy.
     *
     * @return list<string>
     */
    private function storedForms(string $name): array
    {
        return array_values(array_unique([$name, htmlentities($name, ENT_QUOTES, 'UTF-8')]));
    }

    private function nameContains(QueryBuilder $qb, string $value): string
    {
        return (string) $qb->expr()->or(...array_map(
            fn (string $form): string => $qb->expr()->like('g.name', $qb->createNamedParameter($this->containing($form))),
            $this->storedForms($value),
        ));
    }

    /**
     * A float is bound as a string: PDO has no float type, and the text keeps every digit.
     */
    private function parameterType(float|int|string|null $value): ParameterType
    {
        return match (true) {
            $value === null => ParameterType::NULL,
            is_int($value) => ParameterType::INTEGER,
            default => ParameterType::STRING,
        };
    }

    /**
     * @param Collection<GraphTemplateId> $ids
     *
     * @return list<int>
     */
    private function idValues(Collection $ids): array
    {
        return array_values(array_unique(array_map(static fn (GraphTemplateId $id): int => $id->value, $ids->toArray())));
    }

    /**
     * @param list<RowTypeAlias> $rows
     *
     * @return Collection<GraphTemplate>
     */
    private function createGraphTemplates(array $rows): Collection
    {
        return new Collection(
            array_map(fn (array $row): GraphTemplate => $this->transformer->transform($row), $rows),
            GraphTemplate::class,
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
