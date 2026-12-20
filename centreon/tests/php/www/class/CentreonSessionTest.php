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

use CentreonSession;
use PHPUnit\Framework\TestCase;
use Tests\www\class\Double\FakeSessionDatabase;

require_once __DIR__ . '/../../../../www/class/centreonSession.class.php';

final class CentreonSessionTest extends TestCase
{
    public function testItRecordsTheLastContactAndThePageOfAReactPage(): void
    {
        $db = new FakeSessionDatabase();
        $before = time();

        CentreonSession::recordActivity($db, 'abc', '192.0.2.1', 50120);

        self::assertCount(1, $db->writes);
        ['query' => $query, 'parameters' => $parameters] = $db->writes[0];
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
        $db = new FakeSessionDatabase();

        CentreonSession::recordActivity($db, 'abc', '192.0.2.1');

        ['query' => $query, 'parameters' => $parameters] = $db->writes[0];
        self::assertSame(
            'UPDATE `session` SET `last_reload` = :lastReload, `ip_address` = :ipAddress WHERE `session_id` = :sessionId',
            $query,
        );
        self::assertArrayNotHasKey('currentPage', $parameters);
        self::assertSame('192.0.2.1', $parameters['ipAddress']);
    }

    /**
     * Runs keepAlive(), the part of updateSession() after session_start(), which PHPUnit forbids once it has written
     * output.
     */
    public function testKeepAliveRecordsTheActivityAndThePageOfAKnownSession(): void
    {
        $db = new FakeSessionDatabase();
        $db->addSession('known-session', currentPage: 504);
        $_SERVER['REMOTE_ADDR'] = '192.0.2.60';

        self::assertTrue(CentreonSession::keepAlive($db, 'known-session', 50120));

        self::assertSame(50120, $db->sessions['known-session']['current_page']);
        self::assertSame('192.0.2.60', $db->sessions['known-session']['ip_address']);
        self::assertNotNull($db->sessions['known-session']['last_reload']);
    }

    public function testKeepAliveExtendsTheTokenByTheSessionExpiration(): void
    {
        $db = new FakeSessionDatabase();
        $db->addSession('known-session', currentPage: 504);
        $before = time();

        self::assertTrue(CentreonSession::keepAlive($db, 'known-session'));

        self::assertCount(2, $db->writes);
        ['query' => $query, 'parameters' => $parameters] = $db->writes[1];
        self::assertSame(
            'UPDATE `security_token` SET `expiration_date` = :expirationDate WHERE `token` = :sessionId',
            $query,
        );
        self::assertSame('known-session', $parameters['sessionId']);
        // the fake database sets the session expiration to 120 minutes
        self::assertGreaterThanOrEqual($before + 120 * 60, $parameters['expirationDate']);
        self::assertLessThanOrEqual(time() + 120 * 60, $parameters['expirationDate']);
    }

    public function testKeepAliveWritesNothingForAnUnknownSession(): void
    {
        $db = new FakeSessionDatabase();
        $db->addSession('another-session', currentPage: 504);

        self::assertFalse(CentreonSession::keepAlive($db, 'unknown-session', 50120));
        self::assertFalse(CentreonSession::keepAlive($db, '', 50120));

        self::assertSame([], $db->writes);
        self::assertSame(['last_reload' => null, 'ip_address' => null, 'current_page' => 504], $db->sessions['another-session']);
    }
}
