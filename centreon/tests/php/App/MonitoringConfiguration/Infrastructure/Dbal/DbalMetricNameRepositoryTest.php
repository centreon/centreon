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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Dbal;

use App\MonitoringConfiguration\Domain\Aggregate\MetricName\MetricName;
use App\MonitoringConfiguration\Domain\Repository\Criteria\MetricNameCriteria;
use App\MonitoringConfiguration\Infrastructure\Dbal\DbalMetricNameRepository;
use App\MonitoringConfiguration\Infrastructure\Dbal\MetricNameTransformer;
use App\Shared\Domain\Repository\Pagination;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Each test runs in a transaction rolled back afterwards, and searches on a tag of its own.
 */
final class DbalMetricNameRepositoryTest extends KernelTestCase
{
    private Connection $connection;

    private DbalMetricNameRepository $repository;

    private string $tag;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $this->connection = $connection;

        $this->repository = new DbalMetricNameRepository($connection, new MetricNameTransformer());
        $this->tag = 'mn' . bin2hex(random_bytes(4));
    }

    public function testItListsEachNameOnceInAlphabeticalOrder(): void
    {
        $this->insertMetric(1, "{$this->tag}_b");
        $this->insertMetric(2, "{$this->tag}_b");
        $this->insertMetric(1, "{$this->tag}_a");
        $this->insertMetric(1, mb_strtoupper($this->tag) . '_C');

        $criteria = (new MetricNameCriteria())->withSearch($this->tag);

        self::assertSame([mb_strtoupper($this->tag) . '_C', "{$this->tag}_a", "{$this->tag}_b"], $this->names($criteria));
    }

    public function testTheSearchIgnoresTheCaseAndMatchesItsWildcardsLiterally(): void
    {
        $this->insertMetric(1, "{$this->tag}_Traffic_50%");
        $this->insertMetric(1, "{$this->tag}_traffic_500");

        self::assertSame(["{$this->tag}_Traffic_50%"], $this->names((new MetricNameCriteria())->withSearch(mb_strtoupper($this->tag) . '_TRAFFIC_50%')));
    }

    public function testANameACurveCannotStyleIsNotOffered(): void
    {
        $this->insertMetric(1, "{$this->tag}_" . str_repeat('x', 200));
        $this->insertMetric(1, "{$this->tag}_ok");

        self::assertSame(["{$this->tag}_ok"], $this->names((new MetricNameCriteria())->withSearch($this->tag)));
    }

    public function testAPageEndsWithTheFirstNameOfTheNextOneWhenThereIsOne(): void
    {
        foreach (['a', 'b', 'c'] as $suffix) {
            $this->insertMetric(1, "{$this->tag}_{$suffix}");
        }

        $criteria = (new MetricNameCriteria())->withSearch($this->tag);

        self::assertSame(["{$this->tag}_b", "{$this->tag}_c"], $this->names($criteria->withPagination(new Pagination(2, 1))));
        self::assertSame(["{$this->tag}_c"], $this->names($criteria->withPagination(new Pagination(3, 1))));
    }

    /**
     * @return list<string>
     */
    private function names(MetricNameCriteria $criteria): array
    {
        return array_values(array_map(static fn (MetricName $name): string => $name->value, $this->repository->findAll($criteria)->toArray()));
    }

    private function insertMetric(int $indexId, string $name): void
    {
        $this->connection->insert('metrics', ['index_id' => $indexId, 'metric_name' => $name]);
    }
}
