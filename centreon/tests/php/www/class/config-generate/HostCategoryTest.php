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

namespace Tests\www\class\ConfigGenerate;

use Backend;
use HostCategory;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

require_once __DIR__ . '/../../../../../www/class/config-generate/hostcategory.class.php';

class HostCategoryTest extends TestCase
{
    private HostCategory $hostCategory;

    protected function setUp(): void
    {
        // The constructor boots the backend, which the category cache does not need.
        $this->hostCategory = (new ReflectionClass(HostCategory::class))->newInstanceWithoutConstructor();
    }

    public function testCategoryThatCannotBeLoadedIsQueriedOnce(): void
    {
        // A severity or a disabled category: the query returns no row.
        $this->givenCategoryQueryReturns(false);

        $this->hostCategory->insertHostToCategoryMembers(3, 10, 'host-a');
        $this->hostCategory->insertHostToCategoryMembers(3, 11, 'host-b');

        $this->assertSame([3 => null], $this->getCategories());
    }

    public function testCategoryIsQueriedOnceAndListsEachOfItsHosts(): void
    {
        $this->givenCategoryQueryReturns(['id' => 4, 'tag_name' => 'network']);

        $this->hostCategory->insertHostToCategoryMembers(4, 10, 'host-a');
        $this->hostCategory->insertHostToCategoryMembers(4, 11, 'host-b');

        $this->assertSame(
            [4 => ['id' => 4, 'tag_name' => 'network', 'members' => [10 => 'host-a', 11 => 'host-b']]],
            $this->getCategories()
        );
    }

    /**
     * @param array<string, int|string>|false $row
     */
    private function givenCategoryQueryReturns(array|false $row): void
    {
        $statement = $this->createMock(PDOStatement::class);
        $statement->method('fetch')->willReturn($row);
        $db = $this->createMock(PDO::class);
        $db->expects($this->once())->method('prepare')->willReturn($statement);
        $backend = (new ReflectionClass(Backend::class))->newInstanceWithoutConstructor();
        $backend->db = $db;
        (new ReflectionProperty(HostCategory::class, 'backend_instance'))->setValue($this->hostCategory, $backend);
    }

    /**
     * @return array<int, mixed>
     */
    private function getCategories(): array
    {
        return (new ReflectionProperty(HostCategory::class, 'hostCategories'))->getValue($this->hostCategory);
    }
}
