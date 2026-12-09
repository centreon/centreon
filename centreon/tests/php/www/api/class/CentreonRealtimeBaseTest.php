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

namespace Tests\www\api\class;

use Adaptation\Database\Connection\Collection\QueryParameters;
use CentreonDB;
use CentreonRealtimeBase;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

require_once __DIR__ . '/../../../../../www/api/class/centreon_realtime_base.class.php';

final class CentreonRealtimeBaseTest extends TestCase
{
    public function testGetRealtimeInstanceIdsGivesThePollerIdAndItsUid(): void
    {
        self::assertSame(
            [1, 381049320738128562],
            $this->getRealtimeInstanceIds(1, [1 => '381049320738128562']),
        );
    }

    public function testGetRealtimeInstanceIdsKeepsThePollerIdWhenThePollerHasNoUid(): void
    {
        self::assertSame([1, 1], $this->getRealtimeInstanceIds(1, [1 => null]));
    }

    public function testGetRealtimeInstanceIdsKeepsTheGivenIdWhenNoPollerHasIt(): void
    {
        self::assertSame(
            [381049320738128562, 381049320738128562],
            $this->getRealtimeInstanceIds(381049320738128562, [1 => '381049320738128562']),
        );
    }

    /**
     * @param array<int, string|null> $uidByPollerId the nagios_server table
     *
     * @return array{int, int}
     */
    private function getRealtimeInstanceIds(int $pollerId, array $uidByPollerId): array
    {
        // The constructor opens database connections that are not needed here
        $webService = (new ReflectionClass(CentreonRealtimeBase::class))->newInstanceWithoutConstructor();
        (new ReflectionClass(CentreonRealtimeBase::class))
            ->getProperty('pearDB')
            ->setValue($webService, $this->configurationDatabase($uidByPollerId));

        return (new ReflectionClass(CentreonRealtimeBase::class))
            ->getMethod('getRealtimeInstanceIds')
            ->invoke($webService, $pollerId);
    }

    /**
     * @param array<int, string|null> $uidByPollerId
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

            public function fetchOne(string $query, ?QueryParameters $queryParameters = null): mixed
            {
                foreach ($queryParameters ?? [] as $queryParameter) {
                    if ($queryParameter->getName() === 'pollerId') {
                        $pollerId = $queryParameter->getValue();

                        // A missing row gives false, a NULL uid gives null, as with PDO::FETCH_COLUMN
                        return array_key_exists($pollerId, $this->uidByPollerId)
                            ? $this->uidByPollerId[$pollerId]
                            : false;
                    }
                }

                return false;
            }
        };
    }
}
