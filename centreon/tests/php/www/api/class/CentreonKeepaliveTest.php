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

use CentreonKeepalive;
use CentreonSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RestUnauthorizedException;
use Tests\www\class\Double\FakeSessionDatabase;

require_once __DIR__ . '/../../../../../www/api/class/centreon_keepalive.class.php';
require_once __DIR__ . '/../../../../../www/api/exceptions.php';

final class CentreonKeepaliveTest extends TestCase
{
    private const SESSION_ID = 'keepalivesession';

    public function testItReadsThePageTheReactAppSends(): void
    {
        $logger = $this->logger();

        self::assertSame(50120, CentreonKeepalive::readCurrentPage(['page' => '50120'], $logger));
        self::assertSame([], $logger->records);
    }

    public function testItReadsNoPageFromALegacyPageAndLogsNothing(): void
    {
        $logger = $this->logger();

        self::assertNull(CentreonKeepalive::readCurrentPage([], $logger));
        self::assertSame([], $logger->records);
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function provideInvalidPages(): iterable
    {
        yield 'zero' => ['0', '"0"'];

        yield 'negative' => ['-504', '"-504"'];

        yield 'not a number' => ['abc', '"abc"'];

        yield 'beyond the column' => ['2147483648', '"2147483648"'];

        yield 'a list' => [['504'], '["504"]'];

        yield 'two lines' => ["504\nnext", '"504\nnext"'];
    }

    #[DataProvider('provideInvalidPages')]
    public function testItKeepsThePageLastRecordedWithoutAValidPageAndLogsIt(mixed $page, string $loggedPage): void
    {
        $logger = $this->logger();

        self::assertNull(CentreonKeepalive::readCurrentPage(['page' => $page], $logger));
        self::assertCount(1, $logger->records);
        self::assertSame('warning', $logger->records[0]['level']);
        self::assertSame(['page' => $loggedPage], $logger->records[0]['context']);
    }

    public function testItKeepsTheSessionAliveAndRecordsThePageSent(): void
    {
        $db = new FakeSessionDatabase();
        $db->addSession(self::SESSION_ID, currentPage: 504);
        $before = time();

        $this->keepalive($db, ['page' => '50120'])->getKeepAlive();

        self::assertSame(50120, $db->sessions[self::SESSION_ID]['current_page']);
        self::assertSame('192.0.2.50', $db->sessions[self::SESSION_ID]['ip_address']);
        self::assertGreaterThanOrEqual($before, $db->sessions[self::SESSION_ID]['last_reload']);
        // the session token is extended too
        self::assertCount(2, $db->writes);
        self::assertStringContainsString('UPDATE `security_token`', $db->writes[1]['query']);
    }

    public function testWithoutAPageItKeepsThePageLastRecorded(): void
    {
        $db = new FakeSessionDatabase();
        $db->addSession(self::SESSION_ID, currentPage: 504);

        $this->keepalive($db, [])->getKeepAlive();

        self::assertSame(504, $db->sessions[self::SESSION_ID]['current_page']);
        self::assertSame('192.0.2.50', $db->sessions[self::SESSION_ID]['ip_address']);
    }

    public function testItRefusesAnUnknownSessionAndWritesNothing(): void
    {
        $db = new FakeSessionDatabase();
        $db->addSession('another-session', currentPage: 504);

        try {
            $this->keepalive($db, ['page' => '50120'])->getKeepAlive();
            self::fail('An unknown session must be refused.');
        } catch (RestUnauthorizedException) {
        }

        self::assertSame([], $db->writes);
        self::assertSame(504, $db->sessions['another-session']['current_page']);
    }

    /**
     * The web service as the internal API runs it for the browser of the session. Only the start of the PHP session
     * is left out: PHPUnit has already written to the output, which forbids it.
     *
     * @param array<string, mixed> $arguments
     */
    private function keepalive(FakeSessionDatabase $db, array $arguments): CentreonKeepalive
    {
        $_SERVER['REMOTE_ADDR'] = '192.0.2.50';

        return new class ($db, $arguments, self::SESSION_ID) extends CentreonKeepalive {
            /**
             * @param array<string, mixed> $arguments
             */
            public function __construct(FakeSessionDatabase $db, array $arguments, private readonly string $sessionId)
            {
                $this->pearDB = $db;
                $this->arguments = $arguments;
            }

            protected function createSession(): CentreonSession
            {
                return new class ($this->sessionId) extends CentreonSession {
                    public function __construct(private readonly string $sessionId)
                    {
                    }

                    public function updateSession($pearDB, ?int $currentPage = null): bool
                    {
                        return self::keepAlive($pearDB, $this->sessionId, $currentPage);
                    }
                };
            }
        };
    }

    /**
     * @return AbstractLogger&object{records: list<array{level: string, context: array<array-key, mixed>}>}
     */
    private function logger(): AbstractLogger
    {
        return new class () extends AbstractLogger {
            /** @var list<array{level: string, context: array<array-key, mixed>}> */
            public array $records = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = ['level' => (string) $level, 'context' => $context];
            }
        };
    }
}
