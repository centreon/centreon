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

use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveMetricName;
use App\MonitoringConfiguration\Domain\Aggregate\MetricName\MetricName;
use App\MonitoringConfiguration\Domain\Repository\Criteria\MetricNameCriteria;
use App\MonitoringConfiguration\Domain\Repository\MetricNameRepository;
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
 * Reads the metrics of the real-time database. The names longer than a curve can style are never offered.
 *
 * @phpstan-type RowTypeAlias = array{metric_name: string}
 */
final readonly class DbalMetricNameRepository extends DbalRepository implements MetricNameRepository
{
    use DbalCriteriaApplierTrait;

    /**
     * @param TransformerInterface<RowTypeAlias, MetricName> $transformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.realtime_connection')]
        private Connection $connection,

        #[Autowire(service: MetricNameTransformer::class)]
        private TransformerInterface $transformer,
    ) {
    }

    public function findAll(MetricNameCriteria $criteria): Collection
    {
        $qb = $this->matching($criteria)
            ->select('DISTINCT m.metric_name')
            ->orderBy('m.metric_name');

        if (($pagination = $criteria->getPagination()) instanceof Pagination) {
            $this->applyPagination($qb, $pagination);
        }

        /** @var list<RowTypeAlias> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        return new Collection(
            array_map(fn (array $row): MetricName => $this->transformer->transform($row), $rows),
            MetricName::class,
        );
    }

    public function countAll(MetricNameCriteria $criteria): int
    {
        return $this->countMatching($this->matching($criteria), 'COUNT(DISTINCT m.metric_name)');
    }

    private function matching(MetricNameCriteria $criteria): QueryBuilder
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->from('metrics', 'm')
            // only the names a curve can style: a nameless or longer one is left out
            ->where("m.metric_name IS NOT NULL AND m.metric_name != ''")
            ->andWhere($qb->expr()->lte('CHAR_LENGTH(m.metric_name)', $qb->createNamedParameter(GraphCurveMetricName::MAX_LENGTH, ParameterType::INTEGER)));

        if (($search = $criteria->getSearch()) !== null) {
            // the column has a binary collation: both sides are lowercased for a case-insensitive search
            $qb->andWhere($qb->expr()->like(
                'LOWER(m.metric_name)',
                $qb->createNamedParameter('%' . addcslashes(mb_strtolower($search), '%_\\') . '%'),
            ));
        }

        return $qb;
    }
}
