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

use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveId;
use App\MonitoringConfiguration\Domain\Exception\GraphCurveNotFoundException;
use App\MonitoringConfiguration\Infrastructure\Dbal\DbalGraphCurveRepository;
use App\MonitoringConfiguration\Infrastructure\Dbal\GraphCurveTransformer;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\MariaDB1060Platform;
use Doctrine\DBAL\Query\Expression\ExpressionBuilder;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Result;
use PHPUnit\Framework\TestCase;

/**
 * A change of the default only waits for a concurrent one, instead of deadlocking with it, when it locks every row
 * it involves in a single locking read, in the order of their ids, before it writes. Lock waits need two
 * connections, which the integration suite does not give: the statements are pinned here instead.
 */
final class DbalGraphCurveRepositoryLockTest extends TestCase
{
    /** @var list<string> */
    private array $statements = [];

    public function testMakingTheDefaultLocksTheNewAndTheCurrentDefaultsInOrderBeforeWriting(): void
    {
        $this->repository(lockedIds: ['3', '7'])->makeDefault(new GraphCurveId(7));

        self::assertCount(2, $this->statements);
        self::assertMatchesRegularExpression(
            '/^SELECT gct\\.compo_id FROM giv_components_template gct WHERE \\(gct\\.compo_id = :\\w+\\) OR \\(gct\\.default_tpl1 = :\\w+\\) ORDER BY gct\\.compo_id ASC FOR UPDATE$/',
            $this->statements[0],
        );
        self::assertStringStartsWith('UPDATE giv_components_template SET default_tpl1 = CASE', $this->statements[1]);
    }

    public function testACurveDeletedMeanwhileDoesNotTakeTheDefault(): void
    {
        try {
            $this->repository(lockedIds: ['3'])->makeDefault(new GraphCurveId(7));
            self::fail('A deleted curve cannot become the default.');
        } catch (GraphCurveNotFoundException) {
        }

        self::assertCount(1, $this->statements, 'the current default is left as it is');
    }

    /**
     * @param list<string> $lockedIds what the locking read returns
     */
    private function repository(array $lockedIds): DbalGraphCurveRepository
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn(new MariaDB1060Platform());
        $connection->method('createExpressionBuilder')->willReturnCallback(static fn (): ExpressionBuilder => new ExpressionBuilder($connection));
        $connection->method('createQueryBuilder')->willReturnCallback(static fn (): QueryBuilder => new QueryBuilder($connection));
        $connection->method('executeQuery')->willReturnCallback(function (string $sql) use ($lockedIds): Result {
            $this->statements[] = $sql;
            $result = $this->createMock(Result::class);
            $result->method('fetchFirstColumn')->willReturn($lockedIds);

            return $result;
        });
        $connection->method('executeStatement')->willReturnCallback(function (string $sql): int {
            $this->statements[] = $sql;

            return 1;
        });

        return new DbalGraphCurveRepository($connection, new GraphCurveTransformer());
    }
}
