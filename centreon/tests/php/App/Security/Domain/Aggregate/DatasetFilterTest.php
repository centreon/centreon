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

namespace Tests\App\Security\Domain\Aggregate;

use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\DatasetFilter;
use App\Security\Domain\Aggregate\DatasetFilterId;
use App\Security\Domain\Aggregate\DatasetId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DatasetFilterTest extends TestCase
{
    public function testOnlyAServiceGroupFilterIsOnServiceGroups(): void
    {
        self::assertTrue($this->filter(type: 'servicegroup')->isOnServiceGroups());
        self::assertFalse($this->filter(type: 'hostgroup')->isOnServiceGroups());
        self::assertFalse($this->filter(type: 'all')->isOnServiceGroups());
        self::assertFalse($this->filter(type: null)->isOnServiceGroups());
    }

    /**
     * @return iterable<string, array{?string, ?string}>
     */
    public static function provideResourceIds(): iterable
    {
        yield 'appended last' => ['3,4', '3,4,7'];

        yield 'already listed' => ['3,7,4', '3,7,4'];

        yield 'duplicates dropped, first place kept' => ['4,3,4,3', '4,3,7'];

        yield 'duplicates dropped when already listed' => ['7,3,7', '7,3'];

        yield 'listed with spaces' => [' 7 ,3', ' 7 ,3'];

        yield 'listed with a leading zero' => ['3,07', '3,07'];

        yield 'not a number' => ['7abc', '7abc,7'];

        yield 'empty: every resource, left as stored' => ['', null];

        yield 'unset: every resource, left as stored' => [null, null];
    }

    #[DataProvider('provideResourceIds')]
    public function testItAddsTheResourceIdOnceAndDropsDuplicates(?string $stored, ?string $expected): void
    {
        self::assertSame($expected, $this->filter(resourceIds: $stored)->resourceIdsWith(7));
    }

    /**
     * @return iterable<string, array{?string, bool}>
     */
    public static function provideListings(): iterable
    {
        yield 'listed' => ['3,7', true];

        yield 'listed with spaces' => [' 7 ,3', true];

        yield 'listed with a leading zero' => ['3,07', true];

        yield 'only a longer id' => ['17,70', false];

        yield 'not a number' => ['7abc', false];

        yield 'empty: every resource, none listed' => ['', false];

        yield 'unset: every resource, none listed' => [null, false];
    }

    #[DataProvider('provideListings')]
    public function testItListsAResourceIdWhenAnEntryEqualsItNumerically(?string $stored, bool $expected): void
    {
        self::assertSame($expected, $this->filter(resourceIds: $stored)->lists(7));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideResourceIdsWithout(): iterable
    {
        yield 'removed' => ['3,7,4', '3,4'];

        yield 'every equal entry removed, duplicates dropped' => ['4,7,3,07,4', '4,3'];

        yield 'not listed' => ['3,17', '3,17'];

        yield 'only entry' => ['7', ''];
    }

    #[DataProvider('provideResourceIdsWithout')]
    public function testItRemovesTheResourceIdAndDropsDuplicates(string $stored, string $expected): void
    {
        self::assertSame($expected, $this->filter(resourceIds: $stored)->resourceIdsWithout(7));
    }

    public function testAFilterIsUnderItsParentOnly(): void
    {
        $parent = $this->filter(id: 1);
        $child = $this->filter(id: 2, parentId: 1);

        self::assertTrue($child->isUnder($parent));
        self::assertFalse($parent->isUnder($child));
        self::assertFalse($this->filter(id: 3, parentId: 2)->isUnder($parent));
        self::assertFalse($this->filter(id: 4)->isUnder($parent));
    }

    private function filter(?string $type = 'servicegroup', ?string $resourceIds = '3', int $id = 1, ?int $parentId = null): DatasetFilter
    {
        return new DatasetFilter(
            new DatasetFilterId($id),
            new DatasetId(2),
            'dataset_for_rule_5_1',
            new AccessGroupId(5),
            $type,
            $resourceIds,
            $parentId === null ? null : new DatasetFilterId($parentId),
        );
    }
}
