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

namespace Tests\www\class;

use Adaptation\Database\Connection\Collection\QueryParameters;
use Adaptation\Database\Connection\ValueObject\QueryParameter;
use CentreonDB;
use CentreonSession;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../../www/class/centreonSession.class.php';

final class CentreonSessionTest extends TestCase
{
    public function testItRecordsTheLastContactAndThePageOfAReactPage(): void
    {
        $db = $this->recordingDatabase();
        $before = time();

        CentreonSession::recordActivity($db, 'abc', '192.0.2.1', 50120);

        self::assertCount(1, $db->statements);
        [$query, $parameters] = $db->statements[0];
        self::assertSame(
            'UPDATE `session` SET `last_reload` = :lastReload, `ip_address` = :ipAddress, `current_page` = :currentPage'
            . ' WHERE `session_id` = :sessionId',
            $query,
        );
        self::assertSame('192.0.2.1', $parameters['ipAddress']);
        self::assertSame('abc', $parameters['sessionId']);
        self::assertSame(50120, $parameters['currentPage']);
        self::assertGreaterThanOrEqual($before, $parameters['lastReload']);
    }

    public function testItKeepsThePageWhenNoneIsGiven(): void
    {
        $db = $this->recordingDatabase();

        CentreonSession::recordActivity($db, 'abc', '192.0.2.1');

        [$query, $parameters] = $db->statements[0];
        self::assertStringNotContainsString('current_page', $query);
        self::assertArrayNotHasKey('currentPage', $parameters);
        self::assertSame('192.0.2.1', $parameters['ipAddress']);
    }

    /**
     * @return CentreonDB&object{statements: list<array{string, array<string, mixed>}>}
     */
    private function recordingDatabase(): CentreonDB
    {
        return new class () extends CentreonDB {
            /** @var list<array{string, array<string, mixed>}> */
            public array $statements = [];

            public function __construct()
            {
            }

            public function executeStatement(string $query, ?QueryParameters $queryParameters = null): int
            {
                $parameters = [];
                /** @var QueryParameter $queryParameter */
                foreach ($queryParameters ?? [] as $queryParameter) {
                    $parameters[$queryParameter->getName()] = $queryParameter->getValue();
                }
                $this->statements[] = [$query, $parameters];

                return 1;
            }
        };
    }
}
