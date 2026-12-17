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

namespace Tests\www\include\common;

use Adaptation\Database\Connection\Collection\QueryParameters;
use CentreonDB;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../../../www/include/common/sqlCommonFunction.php';

final class SqlCommonFunctionTest extends TestCase
{
    public function testGetPollerRealtimeInstanceIdsGivesThePollerIdsAndTheirUids(): void
    {
        self::assertSame(
            [1, 3, 381049320738128562, 381049320759100360],
            getPollerRealtimeInstanceIds(
                $this->configurationDatabase([
                    1 => '381049320738128562',
                    2 => '381049320750711124',
                    3 => '381049320759100360',
                ]),
                [1, 3],
            ),
        );
    }

    public function testGetPollerRealtimeInstanceIdsKeepsThePollerIdsWhenThePollersHaveNoUid(): void
    {
        self::assertSame(
            [1, 2],
            getPollerRealtimeInstanceIds($this->configurationDatabase([1 => null, 2 => null]), [1, 2]),
        );
    }

    public function testGetPollerRealtimeInstanceIdsKeepsTheGivenIdsWhenNoPollerHasThem(): void
    {
        self::assertSame(
            [381049320738128562],
            getPollerRealtimeInstanceIds(
                $this->configurationDatabase([1 => '381049320738128562']),
                [381049320738128562],
            ),
        );
    }

    public function testGetPollerRealtimeInstanceIdsGivesNothingForNoPoller(): void
    {
        self::assertSame([], getPollerRealtimeInstanceIds($this->configurationDatabase([1 => '1']), []));
    }

    /**
     * @param array<int, string|null> $uidByPollerId the nagios_server table
     */
    private function configurationDatabase(array $uidByPollerId): CentreonDB
    {
        return new class ($uidByPollerId) extends CentreonDB {
            /**
             * @param array<int, string|null> $uidByPollerId
             */
            public function __construct(private readonly array $uidByPollerId)
            {
            }

            /**
             * Gives the non-null uids of the pollers whose ids are bound.
             *
             * @return list<string>
             */
            public function fetchFirstColumn(string $query, ?QueryParameters $queryParameters = null): array
            {
                $pollerUids = [];
                foreach ($queryParameters ?? [] as $queryParameter) {
                    $pollerUid = $this->uidByPollerId[$queryParameter->getValue()] ?? null;
                    if ($pollerUid !== null) {
                        $pollerUids[] = $pollerUid;
                    }
                }

                return $pollerUids;
            }
        };
    }
}
