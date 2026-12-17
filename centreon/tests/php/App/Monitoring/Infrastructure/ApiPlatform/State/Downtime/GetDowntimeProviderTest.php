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
 * The HTTP wiring of reading a downtime: route, access gate, item format and not-found answers.
 */
final class GetDowntimeProviderTest extends ApiTestCase
{
    use DowntimesApiTestTrait;
    use InsertsRealTimeRows;
    private const URI = '/api/monitoring/downtimes/';

    private Connection $connection;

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

        $this->hostName = 'web-' . bin2hex(random_bytes(4));
        $this->hostId = $this->insertHost($this->hostName, $this->insertPoller());
        $this->serviceId = $this->insertService($this->hostId, 'meta_3', displayName: 'Total traffic');
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('GET', self::URI . $this->insertDowntime($this->hostId));

        self::assertResponseStatusCodeSame(401);
    }

    public function testItIsForbiddenWithoutTheDowntimesPage(): void
    {
        $downtimeId = $this->insertDowntime($this->hostId);
        $user = $this->loginAsDowntimeUser($this->connection, accessRight: null, actions: [self::SCHEDULE_HOST_DOWNTIMES, self::SCHEDULE_SERVICE_DOWNTIMES]);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId);

        $response = $this->request('GET', self::URI . $downtimeId);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to view downtimes', $response->toArray(false)['message']);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function provideAccessRights(): iterable
    {
        yield 'read-only' => [self::ACL_ACCESS_READ_ONLY];

        yield 'read-write' => [self::ACL_ACCESS_READ_WRITE];
    }

    #[DataProvider('provideAccessRights')]
    public function testItReturnsAServiceDowntimeTheUserMaySee(int $accessRight): void
    {
        $now = time();
        $downtimeId = $this->insertDowntime($this->hostId, $this->serviceId, [
            'author' => 'jdoe',
            'comment_data' => '[Downtime cycle #3]<b>Weekly</b> backup',
            'entry_time' => 1_700_000_000,
            'start_time' => $now - 600,
            'end_time' => $now + 3000,
            'actual_start_time' => $now - 300,
            'duration' => 1800,
            'fixed' => 0,
            'started' => 1,
        ]);
        $user = $this->loginAsDowntimeUser($this->connection, $accessRight);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId, $this->serviceId);

        $body = $this->request('GET', self::URI . $downtimeId, ['headers' => ['accept' => 'application/json']])->toArray();

        self::assertResponseStatusCodeSame(200);
        $times = [];
        foreach (['entry_time', 'start_time', 'end_time', 'actual_start_time'] as $field) {
            self::assertIsString($body[$field]);
            $times[$field] = (new \DateTimeImmutable($body[$field]))->getTimestamp();
            unset($body[$field]);
        }
        self::assertSame(['entry_time' => 1_700_000_000, 'start_time' => $now - 600, 'end_time' => $now + 3000, 'actual_start_time' => $now - 300], $times);
        self::assertSame(
            [
                'id' => $downtimeId,
                'resource_type' => 'service',
                'host' => ['id' => $this->hostId, 'name' => $this->hostName],
                'service' => ['id' => $this->serviceId, 'name' => 'Total traffic', 'description' => 'meta_3'],
                'author' => 'jdoe',
                // stored text is returned as is: rendering it as plain text is the client's job
                'comment' => '[Downtime cycle #3]<b>Weekly</b> backup',
                'duration' => 1800,
                'fixed' => false,
                'status' => 'in_progress',
                'is_recurrent' => true,
                'is_cancellable' => true,
            ],
            $body,
        );
    }

    public function testAHostDowntimeHasNoServiceAndUnsetValuesAreLeftOut(): void
    {
        $downtimeId = $this->insertDowntime($this->hostId, columns: ['author' => null]);
        $this->login();

        $body = $this->request('GET', self::URI . $downtimeId, ['headers' => ['accept' => 'application/json']])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame('host', $body['resource_type']);
        self::assertSame('scheduled', $body['status']);
        self::assertTrue($body['fixed']);
        self::assertFalse($body['is_recurrent']);
        foreach (['service', 'author', 'actual_start_time', 'actual_end_time'] as $field) {
            self::assertArrayNotHasKey($field, $body);
        }
    }

    public function testTheTimesTheBrokerDidNotStoreAreLeftOut(): void
    {
        $downtimeId = $this->insertDowntime($this->hostId, columns: ['entry_time' => null, 'start_time' => null, 'end_time' => 0]);
        $this->login();

        $body = $this->request('GET', self::URI . $downtimeId, ['headers' => ['accept' => 'application/json']])->toArray();

        self::assertResponseStatusCodeSame(200);
        foreach (['entry_time', 'start_time', 'end_time'] as $field) {
            self::assertArrayNotHasKey($field, $body);
        }
        self::assertSame('finished', $body['status']);
    }

    public function testAFinishedOrCancelledDowntimeIsStillReadable(): void
    {
        $finishedId = $this->insertDowntime($this->hostId, columns: ['started' => 1, 'actual_end_time' => 1_700_000_500]);
        $cancelledId = $this->insertDowntime($this->hostId, columns: ['cancelled' => 1, 'deletion_time' => 1_700_000_500]);
        $this->login();

        $finished = $this->request('GET', self::URI . $finishedId)->toArray();
        self::assertSame('finished', $finished['status']);
        self::assertFalse($finished['is_cancellable']);
        $cancelled = $this->request('GET', self::URI . $cancelledId)->toArray();
        self::assertSame('cancelled', $cancelled['status']);
        self::assertFalse($cancelled['is_cancellable']);
    }

    public function testAnActiveDowntimeOfADeletedPollerOrWithoutEngineIdCannotBeCancelled(): void
    {
        $deletedPollerId = $this->insertPoller();
        $this->realTimeConnection->update('instances', ['deleted' => 1], ['instance_id' => $deletedPollerId]);
        $orphanId = $this->insertDowntime($this->hostId, columns: ['instance_id' => $deletedPollerId, 'started' => 1]);
        $noEngineIdId = $this->insertDowntime($this->hostId, columns: ['internal_id' => null, 'started' => 1]);
        $this->login();

        foreach ([$orphanId, $noEngineIdId] as $downtimeId) {
            $body = $this->request('GET', self::URI . $downtimeId)->toArray();
            self::assertSame('in_progress', $body['status']);
            self::assertFalse($body['is_cancellable']);
        }
    }

    public function testAnUnknownDowntimeIsNotFound(): void
    {
        $this->login();

        $this->request('GET', self::URI . '2100000000');

        self::assertResponseStatusCodeSame(404);
    }

    public function testAnIdBeyondTheIntegerRangeIsNotFound(): void
    {
        $this->login();

        // one above PHP_INT_MAX, then far beyond it
        $this->request('GET', self::URI . '9223372036854775808');
        self::assertResponseStatusCodeSame(404);

        $this->request('GET', self::URI . str_repeat('9', 40));
        self::assertResponseStatusCodeSame(404);
    }

    public function testADowntimeOutsideTheScopeOfARestrictedUserIsNotFound(): void
    {
        $downtimeId = $this->insertDowntime($this->hostId, $this->serviceId);
        $user = $this->loginAsDowntimeUser($this->connection, self::ACL_ACCESS_READ_ONLY);
        // the host is granted, not its service
        $this->grantInAclCache($user['accessGroupId'], $this->hostId);

        $this->request('GET', self::URI . $downtimeId);

        self::assertResponseStatusCodeSame(404);
    }
}
