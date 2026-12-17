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

use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceTemplatePair;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplatePairChoice\ServiceTemplatePairChoice;
use App\MonitoringConfiguration\Domain\Repository\Criteria\ServiceTemplatePairChoiceCriteria;
use App\MonitoringConfiguration\Domain\Repository\ServiceTemplatePairChoiceRepository;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Infrastructure\Dbal\DbalCriteriaApplierTrait;
use App\Shared\Infrastructure\Dbal\DbalRepository;
use App\Shared\Infrastructure\TransformerInterface;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @phpstan-type RowTypeAlias = array{
 *   host_id: int|string,
 *   host_name: string,
 *   service_id: int|string,
 *   service_description: string,
 * }
 */
final readonly class DbalServiceTemplatePairChoiceRepository extends DbalRepository implements ServiceTemplatePairChoiceRepository
{
    use DbalCriteriaApplierTrait;

    /**
     * @param TransformerInterface<RowTypeAlias, ServiceTemplatePairChoice> $transformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,

        #[Autowire(service: ServiceTemplatePairChoiceTransformer::class)]
        private TransformerInterface $transformer,
    ) {
    }

    public function findAll(ServiceTemplatePairChoiceCriteria $criteria): Collection
    {
        $qb = $this->matching($criteria);
        if (! $qb instanceof QueryBuilder) {
            return new Collection([], ServiceTemplatePairChoice::class);
        }

        $qb->select('ht.host_id', 'ht.host_name', 'st.service_id', 'st.service_description')
            // A link row may be duplicated: a pair is offered once.
            ->groupBy('ht.host_id', 'st.service_id')
            // The ids make the page order deterministic between two equal names.
            ->orderBy('ht.host_name')
            ->addOrderBy('st.service_description')
            ->addOrderBy('ht.host_id')
            ->addOrderBy('st.service_id');

        if (($pagination = $criteria->getPagination()) instanceof Pagination) {
            $this->applyPagination($qb, $pagination);
        }

        /** @var list<RowTypeAlias> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        return $this->createServiceTemplatePairChoices($rows);
    }

    public function countAll(ServiceTemplatePairChoiceCriteria $criteria): int
    {
        $qb = $this->matching($criteria);

        // A link row may be duplicated: a pair counts once.
        return $qb instanceof QueryBuilder ? $this->countMatching($qb, 'COUNT(DISTINCT ht.host_id, st.service_id)') : 0;
    }

    /**
     * The query of the offered pairs, without its selection, grouping, order or page; null when it can match nothing.
     */
    private function matching(ServiceTemplatePairChoiceCriteria $criteria): ?QueryBuilder
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->from('host_service_relation', 'hsr')
            ->innerJoin('hsr', 'host', 'ht', "ht.host_id = hsr.host_host_id AND ht.host_register = '0'")
            ->innerJoin('hsr', 'service', 'st', "st.service_id = hsr.service_service_id AND st.service_register = '0'")
            // Both names are nullable columns: a nameless row is left out rather than failing the whole listing. A
            // blank name is left out too: the columns' PAD SPACE collation makes it equal to ''.
            ->where("ht.host_name IS NOT NULL AND ht.host_name != ''")
            ->andWhere("st.service_description IS NOT NULL AND st.service_description != ''");

        if (($value = $criteria->getHostTemplateOrServiceTemplateName()) !== null) {
            $pattern = $qb->createNamedParameter('%' . addcslashes($value, '%_\\') . '%');
            $qb->andWhere($qb->expr()->or(
                $qb->expr()->like('ht.host_name', $pattern),
                $qb->expr()->like('st.service_description', $pattern),
            ));
        }

        if (($pairs = $criteria->getPairs()) instanceof Collection) {
            if (count($pairs) === 0) {
                return null;
            }
            $qb->andWhere($qb->expr()->or(...array_map(
                static fn (ServiceTemplatePair $pair): string => (string) $qb->expr()->and(
                    $qb->expr()->eq('ht.host_id', $qb->createNamedParameter($pair->hostTemplateId->value, ParameterType::INTEGER)),
                    $qb->expr()->eq('st.service_id', $qb->createNamedParameter($pair->serviceTemplateId->value, ParameterType::INTEGER)),
                ),
                array_values($pairs->toArray()),
            )));
        }

        return $qb;
    }

    /**
     * @param list<RowTypeAlias> $rows
     *
     * @return Collection<ServiceTemplatePairChoice>
     */
    private function createServiceTemplatePairChoices(array $rows): Collection
    {
        return new Collection(
            array_map(fn (array $row): ServiceTemplatePairChoice => $this->transformer->transform($row), $rows),
            ServiceTemplatePairChoice::class,
        );
    }
}
