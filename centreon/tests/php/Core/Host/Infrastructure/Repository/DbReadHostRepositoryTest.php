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

beforeEach(function (): void {
    $this->db = $this->createMock(DatabaseConnection::class);
    $this->db->method('getConnectionConfig')->willReturn(
        new ConnectionConfig('localhost', 'user', 'password', 'centreon', 'centreon_storage')
    );
    $this->repository = new DbReadHostRepository($this->db);

    /**
     * @param list<array{child_id: int|string, parent_id: int|string, order: int|string}> $rows
     */
    $this->mockTemplateRows = function (array $rows): void {
        $statement = $this->createMock(\PDOStatement::class);
        $statement->method('fetchAll')->willReturn($rows);
        $this->db->method('prepare')->willReturn($statement);
    };

    $this->relation = static fn (int $childId, int $parentId, int $order): array => [
        'parent_id' => $parentId,
        'child_id' => $childId,
        'order' => $order,
    ];
});

it('returns an empty array without querying the database when no host ID is given', function (): void {
    $this->db->expects($this->never())->method('prepare');

    expect($this->repository->findParentsByHostIds([]))->toBe([]);
});

it('returns the whole template tree of each host, with templates shared between hosts', function (): void {
    // Host 1 uses templates 10 then 11, template 10 inherits from 20; host 2 uses template 10.
    ($this->mockTemplateRows)([
        ['child_id' => '1', 'parent_id' => '10', 'order' => '1'],
        ['child_id' => '1', 'parent_id' => '11', 'order' => '2'],
        ['child_id' => '2', 'parent_id' => '10', 'order' => '1'],
        ['child_id' => '10', 'parent_id' => '20', 'order' => '1'],
    ]);

    $parents = $this->repository->findParentsByHostIds([1, 2]);

    expect($parents)->toBe([
        1 => [($this->relation)(1, 10, 1), ($this->relation)(1, 11, 2), ($this->relation)(10, 20, 1)],
        2 => [($this->relation)(2, 10, 1), ($this->relation)(10, 20, 1)],
    ]);
});

it('returns no relation for a host without template', function (): void {
    ($this->mockTemplateRows)([['child_id' => '1', 'parent_id' => '10', 'order' => '1']]);

    expect($this->repository->findParentsByHostIds([3]))->toBe([3 => []]);
});

it('stops on a template cycle', function (): void {
    ($this->mockTemplateRows)([
        ['child_id' => '1', 'parent_id' => '10', 'order' => '1'],
        ['child_id' => '10', 'parent_id' => '11', 'order' => '1'],
        ['child_id' => '11', 'parent_id' => '10', 'order' => '1'],
    ]);

    expect($this->repository->findParentsByHostIds([1]))->toBe([
        1 => [($this->relation)(1, 10, 1), ($this->relation)(10, 11, 1), ($this->relation)(11, 10, 1)],
    ]);
});
