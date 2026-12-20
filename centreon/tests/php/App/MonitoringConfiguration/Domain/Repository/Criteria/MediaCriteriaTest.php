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

namespace Tests\App\MonitoringConfiguration\Domain\Repository\Criteria;

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Repository\Criteria\MediaCriteria;
use App\Shared\Domain\Repository\SortDirectionEnum;
use PHPUnit\Framework\TestCase;

final class MediaCriteriaTest extends TestCase
{
    // Pagination and actor-scoping immutability are covered by PaginableCriteriaTest and
    // ContactGroupCriteriaTest, since this criteria only wires both traits in without overriding them.

    public function testWithNameReturnsANewInstanceAndLeavesTheOriginalUnchanged(): void
    {
        $criteria = MediaCriteria::unscoped();

        $withName = $criteria->withName('foo');

        self::assertNotSame($criteria, $withName);
        self::assertNull($criteria->getName());
        self::assertSame('foo', $withName->getName());
    }

    public function testWithNameAcceptsTheLiteralZero(): void
    {
        // stringNotEmpty(), not notEmpty(): notEmpty() relies on PHP's empty(), which wrongly
        // treats "0" as empty. A media legitimately named "0" must not be rejected.
        $criteria = MediaCriteria::unscoped()->withName('0');

        self::assertSame('0', $criteria->getName());
    }

    public function testWithNameRejectsAnEmptyString(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        MediaCriteria::unscoped()->withName('');
    }

    public function testWithSearchReturnsANewInstanceAndLeavesTheOriginalUnchanged(): void
    {
        $criteria = MediaCriteria::unscoped();

        $withSearch = $criteria->withSearch('logo');

        self::assertNotSame($criteria, $withSearch);
        self::assertNull($criteria->getSearch());
        self::assertSame('logo', $withSearch->getSearch());
    }

    public function testWithSearchAcceptsTheLiteralZero(): void
    {
        self::assertSame('0', MediaCriteria::unscoped()->withSearch('0')->getSearch());
    }

    public function testWithSearchRejectsAnEmptyString(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        MediaCriteria::unscoped()->withSearch('');
    }

    public function testWithFolderReturnsANewInstanceAndLeavesTheOriginalUnchanged(): void
    {
        $criteria = MediaCriteria::unscoped();

        $withFolder = $criteria->withFolder(new MediaDirectoryId(4));

        self::assertNotSame($criteria, $withFolder);
        self::assertNull($criteria->getFolderId());
        self::assertSame(4, $withFolder->getFolderId()?->value);
    }

    public function testInUserFoldersOnlyReturnsANewInstanceAndLeavesTheOriginalUnchanged(): void
    {
        $criteria = MediaCriteria::unscoped();

        $userFoldersOnly = $criteria->inUserFoldersOnly();

        self::assertNotSame($criteria, $userFoldersOnly);
        self::assertFalse($criteria->isInUserFoldersOnly());
        self::assertTrue($userFoldersOnly->isInUserFoldersOnly());
    }

    public function testForImageManagementReturnsANewInstanceAndLeavesTheOriginalUnchanged(): void
    {
        $criteria = MediaCriteria::unscoped();

        $forImageManagement = $criteria->forImageManagement();

        self::assertNotSame($criteria, $forImageManagement);
        self::assertFalse($criteria->isForImageManagement());
        self::assertTrue($forImageManagement->isForImageManagement());
    }

    public function testTheSortableFieldsMapToTheirColumns(): void
    {
        self::assertSame(['name' => 'img.img_path', 'folder' => 'dir.dir_name'], MediaCriteria::unscoped()->getFieldMapping());
    }

    public function testSortsAreKeptInTheOrderGiven(): void
    {
        $criteria = MediaCriteria::unscoped()->withSort('folder', SortDirectionEnum::ASC)->withSort('name', 'DESC');

        self::assertSame(['folder' => SortDirectionEnum::ASC, 'name' => SortDirectionEnum::DESC], $criteria->getSort());
    }
}
