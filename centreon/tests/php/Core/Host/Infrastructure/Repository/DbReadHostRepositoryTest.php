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

namespace Tests\Core\Host\Infrastructure\Repository;

use Adaptation\Database\Connection\Model\ConnectionConfig;
use Centreon\Infrastructure\DatabaseConnection;
use Core\Host\Infrastructure\Repository\DbReadHostRepository;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class DbReadHostRepositoryTest extends TestCase
{
    /** @var DatabaseConnection&MockObject */
    private DatabaseConnection $db;

    private DbReadHostRepository $repository;

    protected function setUp(): void
    {
        $this->db = $this->createMock(DatabaseConnection::class);
        $this->db->method('getConnectionConfig')->willReturn(
            new ConnectionConfig('localhost', 'user', 'password', 'centreon', 'centreon_storage')
        );
        $this->repository = new DbReadHostRepository($this->db);
    }

    public function testFindParentsByHostIdsReturnsEmptyArrayWithoutQueryingWhenNoHostIdIsGiven(): void
    {
        $this->db->expects($this->never())->method('prepare');

        $this->assertSame([], $this->repository->findParentsByHostIds([]));
    }

    public function testFindParentsByHostIdsReturnsWholeTemplateTreeOfEachHostWithSharedTemplates(): void
    {
        // Host 1 uses templates 10 then 11, template 10 inherits from 20; host 2 uses template 10.
        $this->mockTemplateRows([
            ['child_id' => '1', 'parent_id' => '10', 'order' => '1'],
            ['child_id' => '1', 'parent_id' => '11', 'order' => '2'],
            ['child_id' => '2', 'parent_id' => '10', 'order' => '1'],
            ['child_id' => '10', 'parent_id' => '20', 'order' => '1'],
        ]);

        $parents = $this->repository->findParentsByHostIds([1, 2]);

        $this->assertSame(
            [
                1 => [self::relation(1, 10, 1), self::relation(1, 11, 2), self::relation(10, 20, 1)],
                2 => [self::relation(2, 10, 1), self::relation(10, 20, 1)],
            ],
            $parents
        );
    }

    public function testFindParentsByHostIdsReturnsNoRelationForHostWithoutTemplate(): void
    {
        $this->mockTemplateRows([['child_id' => '1', 'parent_id' => '10', 'order' => '1']]);

        $this->assertSame([3 => []], $this->repository->findParentsByHostIds([3]));
    }

    public function testFindParentsByHostIdsStopsOnTemplateCycle(): void
    {
        $this->mockTemplateRows([
            ['child_id' => '1', 'parent_id' => '10', 'order' => '1'],
            ['child_id' => '10', 'parent_id' => '11', 'order' => '1'],
            ['child_id' => '11', 'parent_id' => '10', 'order' => '1'],
        ]);

        $this->assertSame(
            [
                1 => [self::relation(1, 10, 1), self::relation(10, 11, 1), self::relation(11, 10, 1)],
            ],
            $this->repository->findParentsByHostIds([1])
        );
    }

    /**
     * @param list<array{child_id: string, parent_id: string, order: string}> $rows
     */
    private function mockTemplateRows(array $rows): void
    {
        $statement = $this->createMock(\PDOStatement::class);
        $statement->method('fetchAll')->willReturn($rows);
        $this->db->method('prepare')->willReturn($statement);
    }

    /**
     * @return array{parent_id: int, child_id: int, order: int}
     */
    private static function relation(int $childId, int $parentId, int $order): array
    {
        return [
            'parent_id' => $parentId,
            'child_id' => $childId,
            'order' => $order,
        ];
    }
}
