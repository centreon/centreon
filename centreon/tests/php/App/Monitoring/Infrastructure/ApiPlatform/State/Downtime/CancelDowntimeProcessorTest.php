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

namespace Tests\App\Monitoring\Infrastructure\ApiPlatform\State\Downtime;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\App\Monitoring\Infrastructure\ApiPlatform\DowntimesApiTestTrait;
use Tests\App\Monitoring\Infrastructure\InsertsRealTimeRows;
use Tests\App\Shared\ApiTestCase;

/**
 * The HTTP wiring of cancelling a downtime: route, access gates, not-found and conflict answers, and the engine
 * command written.
 */
final class CancelDowntimeProcessorTest extends ApiTestCase
{
    use DowntimesApiTestTrait;
    use InsertsRealTimeRows;
    private const URI = '/api/monitoring/downtimes/';

    private Connection $connection;

    private int $pollerId;

    private int $hostId;

    private int $serviceId;

    private string $hostName;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;
        /** @var Connection $realTimeConnection */
        $realTimeConnection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $this->realTimeConnection = $realTimeConnection;

        $this->pollerId = $this->insertPoller();
        $this->hostName = 'web-' . bin2hex(random_bytes(4));
        $this->hostId = $this->insertHost($this->hostName, $this->pollerId);
        $this->serviceId = $this->insertService($this->hostId, 'ping');

        $this->useTestVarLibDirectory();
    }

    protected function tearDown(): void
    {
        $this->removeTestVarLibDirectory();

        parent::tearDown();
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('DELETE', self::URI . $this->insertDowntime($this->hostId));

        self::assertResponseStatusCodeSame(401);
    }

    public function testItAsksTheEngineHoldingTheDowntimeToCancelIt(): void
    {
        // the host moved to another poller since: the downtime stays with the engine that holds it
        $holderId = $this->insertPoller();
        $downtimeId = $this->insertDowntime($this->hostId, $this->serviceId, ['internal_id' => 81, 'instance_id' => $holderId, 'started' => 1]);
        $this->login();
        $notBefore = time();

        $response = $this->request('DELETE', self::URI . $downtimeId);

        self::assertResponseStatusCodeSame(202);
        self::assertSame('', $response->getContent());
        self::assertSame(["EXTERNALCMD:{$holderId}:[<ts>] DEL_SVC_DOWNTIME;81"], $this->sentCommands($notBefore));
        self::assertCount(1, $this->centcoreEntries());
    }

    public function testADowntimeARecurrentDowntimeScheduledIsCancelledLikeAnyOther(): void
    {
        $downtimeId = $this->insertDowntime($this->hostId, columns: ['internal_id' => 82, 'comment_data' => '[Downtime cycle #4] Weekly backup']);
        $this->login();
        $notBefore = time();

        $this->request('DELETE', self::URI . $downtimeId);

        self::assertResponseStatusCodeSame(202);
        self::assertSame(["EXTERNALCMD:{$this->pollerId}:[<ts>] DEL_HOST_DOWNTIME;82"], $this->sentCommands($notBefore));
    }

    public function testCancellingAHostDowntimeLeavesTheDowntimesOfItsServices(): void
    {
        // as scheduled with the services of the host
        $hostDowntimeId = $this->insertDowntime($this->hostId, columns: ['internal_id' => 82]);
        $serviceDowntimeId = $this->insertDowntime($this->hostId, $this->serviceId, ['internal_id' => 84]);
        $this->login();
        $notBefore = time();

        $this->request('DELETE', self::URI . $hostDowntimeId);

        self::assertResponseStatusCodeSame(202);
        self::assertSame(["EXTERNALCMD:{$this->pollerId}:[<ts>] DEL_HOST_DOWNTIME;82"], $this->sentCommands($notBefore));

        $serviceDowntime = $this->request('GET', self::URI . $serviceDowntimeId, ['headers' => ['accept' => 'application/json']])->toArray();
        self::assertSame('scheduled', $serviceDowntime['status']);
        self::assertTrue($serviceDowntime['is_cancellable']);

        $this->request('DELETE', self::URI . $serviceDowntimeId);

        self::assertResponseStatusCodeSame(202);
        self::assertEqualsCanonicalizing([
            "EXTERNALCMD:{$this->pollerId}:[<ts>] DEL_HOST_DOWNTIME;82",
            "EXTERNALCMD:{$this->pollerId}:[<ts>] DEL_SVC_DOWNTIME;84",
        ], $this->sentCommands($notBefore));
    }

    public function testARestrictedUserWithTheRightsCancelsAHostDowntimeItsAccessGroupsGrant(): void
    {
        $downtimeId = $this->insertDowntime($this->hostId, columns: ['internal_id' => 82]);
        $user = $this->loginAsDowntimeUser($this->connection, self::ACL_ACCESS_READ_WRITE, [self::SCHEDULE_HOST_DOWNTIMES]);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId);
        $notBefore = time();

        $this->request('DELETE', self::URI . $downtimeId);

        self::assertResponseStatusCodeSame(202);
        self::assertSame(["EXTERNALCMD:{$this->pollerId}:[<ts>] DEL_HOST_DOWNTIME;82"], $this->sentCommands($notBefore));
    }

    public function testARestrictedUserWithTheRightsCancelsAServiceDowntimeItsAccessGroupsGrant(): void
    {
        $downtimeId = $this->insertDowntime($this->hostId, $this->serviceId, ['internal_id' => 83]);
        $user = $this->loginAsDowntimeUser($this->connection, self::ACL_ACCESS_READ_WRITE, [self::SCHEDULE_SERVICE_DOWNTIMES]);
        // the service row alone grants its downtimes, not the host row
        $this->grantInAclCache($user['accessGroupId'], $this->hostId, $this->serviceId);
        $notBefore = time();

        $this->request('DELETE', self::URI . $downtimeId);

        self::assertResponseStatusCodeSame(202);
        self::assertSame(["EXTERNALCMD:{$this->pollerId}:[<ts>] DEL_SVC_DOWNTIME;83"], $this->sentCommands($notBefore));
    }

    /**
     * @return iterable<string, array{int|null, list<string>, bool, string}>
     */
    public static function provideMissingRights(): iterable
    {
        $both = [self::SCHEDULE_HOST_DOWNTIMES, self::SCHEDULE_SERVICE_DOWNTIMES];

        yield 'without the page' => [null, $both, false, 'You are not allowed to cancel downtimes'];

        yield 'with the page read-only' => [self::ACL_ACCESS_READ_ONLY, $both, false, 'You are not allowed to cancel downtimes'];

        yield 'a host downtime without the host right' => [self::ACL_ACCESS_READ_WRITE, [self::SCHEDULE_SERVICE_DOWNTIMES], false, 'You are not allowed to cancel this downtime'];

        yield 'a service downtime without the service right' => [self::ACL_ACCESS_READ_WRITE, [self::SCHEDULE_HOST_DOWNTIMES], true, 'You are not allowed to cancel this downtime'];
    }

    /**
     * @param list<string> $actions
     */
    #[DataProvider('provideMissingRights')]
    public function testItIsForbiddenWithoutTheRights(?int $accessRight, array $actions, bool $onService, string $message): void
    {
        $downtimeId = $this->insertDowntime($this->hostId, $onService ? $this->serviceId : 0);
        $user = $this->loginAsDowntimeUser($this->connection, $accessRight, $actions);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId, $this->serviceId);

        $response = $this->request('DELETE', self::URI . $downtimeId);

        self::assertResponseStatusCodeSame(403);
        self::assertSame($message, $response->toArray(false)['message']);
        self::assertSame([], $this->centcoreEntries());
    }

    public function testAnUnknownDowntimeIsNotFound(): void
    {
        $this->login();

        $this->request('DELETE', self::URI . '2100000000');

        self::assertResponseStatusCodeSame(404);
        self::assertSame([], $this->centcoreEntries());
    }

    public function testAnIdBeyondTheIntegerRangeIsNotFound(): void
    {
        $this->login();

        // one above PHP_INT_MAX, then far beyond it
        $this->request('DELETE', self::URI . '9223372036854775808');
        self::assertResponseStatusCodeSame(404);

        $this->request('DELETE', self::URI . str_repeat('9', 40));
        self::assertResponseStatusCodeSame(404);
        self::assertSame([], $this->centcoreEntries());
    }

    public function testADowntimeOutsideTheScopeOfARestrictedUserIsNotFound(): void
    {
        $downtimeId = $this->insertDowntime($this->hostId, $this->serviceId);
        $user = $this->loginAsDowntimeUser($this->connection, self::ACL_ACCESS_READ_WRITE, [self::SCHEDULE_HOST_DOWNTIMES, self::SCHEDULE_SERVICE_DOWNTIMES]);
        // the host is granted, not its service
        $this->grantInAclCache($user['accessGroupId'], $this->hostId);

        $this->request('DELETE', self::URI . $downtimeId);

        self::assertResponseStatusCodeSame(404);
        self::assertSame([], $this->centcoreEntries());
    }

    /**
     * @return iterable<string, array{array<string, int|null>, bool, string}>
     */
    public static function provideDowntimesThatCannotBeCancelled(): iterable
    {
        // as the broker writes it once over: started and ended in the past
        yield 'finished' => [
            ['start_time' => 1_700_000_000, 'end_time' => 1_700_003_600, 'started' => 1, 'actual_start_time' => 1_700_000_000, 'actual_end_time' => 1_700_003_600],
            false,
            'it is no longer scheduled or in progress.',
        ];

        yield 'cancelled' => [['cancelled' => 1, 'deletion_time' => 1_700_000_500], false, 'it is no longer scheduled or in progress.'];

        yield 'never started, its window closed' => [['start_time' => 1_700_000_000, 'end_time' => 1_700_003_600], false, 'it is no longer scheduled or in progress.'];

        yield 'its poller cleared' => [['instance_id' => null, 'started' => 1], false, 'the poller that held it was deleted.'];

        // a deleted poller keeps its row, flagged deleted
        yield 'its poller flagged deleted' => [['started' => 1], true, 'the poller that held it was deleted.'];

        yield 'without engine id' => [['internal_id' => null, 'started' => 1], false, 'the engine holding it never gave it an id.'];
    }

    /**
     * @param array<string, int|null> $columns
     */
    #[DataProvider('provideDowntimesThatCannotBeCancelled')]
    public function testADowntimeThatCannotBeCancelledIsAConflictSayingWhy(array $columns, bool $onDeletedPoller, string $reason): void
    {
        if ($onDeletedPoller) {
            $deletedPollerId = $this->insertPoller();
            $this->realTimeConnection->update('instances', ['deleted' => 1], ['instance_id' => $deletedPollerId]);
            $columns['instance_id'] = $deletedPollerId;
        }
        $downtimeId = $this->insertDowntime($this->hostId, $this->serviceId, $columns);
        $this->login();

        $response = $this->request('DELETE', self::URI . $downtimeId);

        self::assertResponseStatusCodeSame(409);
        self::assertSame("The downtime of the service \"{$this->hostName} / ping\" cannot be cancelled: {$reason}", $response->toArray(false)['message']);
        self::assertSame([], $this->centcoreEntries());
    }

    public function testItAnswersUnavailableWhenTheCommandCannotBeHandedToTheEngine(): void
    {
        $downtimeId = $this->insertDowntime($this->hostId);
        $this->removeCentcoreDirectory();
        $this->login();

        $this->request('DELETE', self::URI . $downtimeId);

        self::assertResponseStatusCodeSame(503);
    }
}
