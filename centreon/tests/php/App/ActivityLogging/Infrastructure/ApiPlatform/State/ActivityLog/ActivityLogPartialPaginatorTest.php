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

namespace Tests\App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog;

use App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog\ActivityLogPartialPaginator;
use PHPUnit\Framework\TestCase;

final class ActivityLogPartialPaginatorTest extends TestCase
{
    public function testItCarriesOnePageWithoutTotal(): void
    {
        $first = new \stdClass();
        $second = new \stdClass();

        $page = new ActivityLogPartialPaginator([$first, $second], currentPage: 3, itemsPerPage: 2);

        self::assertSame([$first, $second], iterator_to_array($page));
        self::assertCount(2, $page);
        self::assertSame(3.0, $page->getCurrentPage());
        self::assertSame(2.0, $page->getItemsPerPage());
    }
}
