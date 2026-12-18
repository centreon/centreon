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
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;
use ServiceCategory;

require_once __DIR__ . '/../../../../../www/class/config-generate/servicecategory.class.php';

class ServiceCategoryTest extends TestCase
{
    private ServiceCategory $serviceCategory;

    protected function setUp(): void
    {
        // The constructor boots the backend, which the category cache does not need.
        $this->serviceCategory = (new ReflectionClass(ServiceCategory::class))->newInstanceWithoutConstructor();
    }

    public function testCategoryThatCannotBeLoadedIsQueriedOnce(): void
    {
        // A severity or a disabled category: the query returns no row.
        $this->givenCategoryQueryReturns(false);

        $this->serviceCategory->insertServiceToServiceCategoryMembers(3, 10, 'Ping');
        $this->serviceCategory->insertServiceToServiceCategoryMembers(3, 11, 'Disk');

        $this->assertSame([3 => null], $this->getCategories());
    }

    public function testCategoryIsQueriedOnceAndListsEachOfItsServices(): void
    {
        $this->givenCategoryQueryReturns(['id' => 4, 'tag_name' => 'network']);

        $this->serviceCategory->insertServiceToServiceCategoryMembers(4, 10, 'Ping');
        $this->serviceCategory->insertServiceToServiceCategoryMembers(4, 11, 'Disk');

        $this->assertSame(
            [4 => ['id' => 4, 'tag_name' => 'network', 'members' => [10 => 'Ping', 11 => 'Disk']]],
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
        (new ReflectionProperty(ServiceCategory::class, 'backend_instance'))->setValue($this->serviceCategory, $backend);
    }

    /**
     * @return array<int, mixed>
     */
    private function getCategories(): array
    {
        return (new ReflectionProperty(ServiceCategory::class, 'serviceCategories'))->getValue($this->serviceCategory);
    }
}
