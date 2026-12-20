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

use App\MonitoringConfiguration\Domain\Repository\Criteria\MediaFolderCriteria;
use PHPUnit\Framework\TestCase;

final class MediaFolderCriteriaTest extends TestCase
{
    // Pagination and actor-scoping immutability are covered by PaginableCriteriaTest and
    // ContactGroupCriteriaTest, since this criteria only wires both traits in without overriding them.

    public function testWithSearchReturnsANewInstanceAndLeavesTheOriginalUnchanged(): void
    {
        $criteria = MediaFolderCriteria::unscoped();

        $withSearch = $criteria->withSearch('logo');

        self::assertNotSame($criteria, $withSearch);
        self::assertNull($criteria->getSearch());
        self::assertSame('logo', $withSearch->getSearch());
    }

    public function testWithSearchAcceptsTheLiteralZero(): void
    {
        self::assertSame('0', MediaFolderCriteria::unscoped()->withSearch('0')->getSearch());
    }

    public function testWithSearchRejectsAnEmptyString(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        MediaFolderCriteria::unscoped()->withSearch('');
    }

    public function testInUserFoldersOnlyReturnsANewInstanceAndLeavesTheOriginalUnchanged(): void
    {
        $criteria = MediaFolderCriteria::unscoped();

        $userFoldersOnly = $criteria->inUserFoldersOnly();

        self::assertNotSame($criteria, $userFoldersOnly);
        self::assertFalse($criteria->isInUserFoldersOnly());
        self::assertTrue($userFoldersOnly->isInUserFoldersOnly());
    }
}
