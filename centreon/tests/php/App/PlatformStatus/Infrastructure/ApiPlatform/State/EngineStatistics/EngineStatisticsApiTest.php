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

namespace Tests\App\PlatformStatus\Infrastructure\ApiPlatform\State\EngineStatistics;

use App\PlatformStatus\Domain\Service\EngineStatisticsReaderInterface;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\App\PlatformStatus\Infrastructure\ApiPlatform\GrantsPlatformStatusTopologyRole;
use Tests\App\PlatformStatus\Infrastructure\Double\FakeEngineStatisticsReader;
use Tests\App\Shared\ApiTestCase;

final class EngineStatisticsApiTest extends ApiTestCase
{
    use GrantsPlatformStatusTopologyRole;
    private const ENDPOINT = '/api/administration/engine_statistics';
    private const PERIOD = ['start' => '2026-10-05T10:00:00Z', 'end' => '2026-10-05T14:00:00+02:00'];

    private Connection $connection;

    private string $tag;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;
        self::getContainer()->set(EngineStatisticsReaderInterface::class, new FakeEngineStatisticsReader());
        // nagios_server.name is a short column
        $this->tag = bin2hex(random_bytes(4));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideOperations(): iterable
    {
        yield 'statistics' => ['/1'];

        yield 'pollers' => ['/pollers'];
    }

    #[DataProvider('provideOperations')]
    public function testItRequiresAuthentication(string $path): void
    {
        $this->request('GET', self::ENDPOINT . $path, ['query' => self::PERIOD]);

        self::assertResponseStatusCodeSame(401);
    }

    #[DataProvider('provideOperations')]
    public function testItIsForbiddenWithoutTheAccessToItsMenu(string $path): void
    {
        // the page of the brokers gives no access to the one of the engines
        $this->loginWithAccessTo(50501, $this->connection, "broker-{$this->tag}");

        $this->request('GET', self::ENDPOINT . $path, ['query' => self::PERIOD]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testItGivesTheStatisticsOverThePeriod(): void
    {
        $pollerId = $this->insertPoller('paris');
        $this->login();

        $body = $this->request('GET', self::ENDPOINT . "/{$pollerId}", ['query' => self::PERIOD])->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame($pollerId, $body['poller_id']);
        self::assertSame("paris-{$this->tag}", $body['poller_name']);
        self::assertSame(['2026-10-05T10:00:00+00:00', '2026-10-05T14:00:00+02:00'], $body['times']);
        self::assertIsArray($body['charts']);
        self::assertCount(1, $body['charts']);
        self::assertIsArray($body['charts'][0]);
        self::assertSame('host_statuses', $body['charts'][0]['name']);
        self::assertIsArray($body['charts'][0]['metrics']);
        self::assertIsArray($body['charts'][0]['metrics'][0]);
        self::assertSame('up', $body['charts'][0]['metrics'][0]['name']);
        // a value that is missing keeps its place, or the next ones would move in time
        self::assertEquals([3, null], $body['charts'][0]['metrics'][0]['values']);
    }

    /**
     * @return iterable<string, array{array<string, string>, int}>
     */
    public static function provideInvalidPeriods(): iterable
    {
        yield 'no period' => [[], 422];

        yield 'no end' => [['start' => '2026-10-05T10:00:00Z'], 422];

        yield 'not a date' => [['start' => 'yesterday', 'end' => '2026-10-05T10:00:00Z'], 422];

        yield 'an end that is the start' => [['start' => '2026-10-05T10:00:00Z', 'end' => '2026-10-05T12:00:00+02:00'], 400];

        yield 'a start before anything was measured' => [['start' => '1970-01-01T00:00:00Z', 'end' => '1970-01-02T00:00:00Z'], 400];

        yield 'more than five years' => [['start' => '2020-10-05T10:00:00Z', 'end' => '2025-10-05T10:00:01Z'], 400];

        yield 'an end before the start' => [['start' => '2026-10-05T10:00:00Z', 'end' => '2026-10-04T10:00:00Z'], 400];
    }

    /**
     * @param array<string, string> $period
     */
    #[DataProvider('provideInvalidPeriods')]
    public function testItRefusesAnInvalidPeriod(array $period, int $statusCode): void
    {
        $pollerId = $this->insertPoller('paris');
        $this->login();

        $this->request('GET', self::ENDPOINT . "/{$pollerId}", ['query' => $period]);

        self::assertResponseStatusCodeSame($statusCode);
    }

    public function testAUserOnlySeesThePollersOfTheirAccessRights(): void
    {
        $visible = $this->insertPoller('visible');
        $hidden = $this->insertPoller('hidden');
        $contactId = $this->loginWithAccessTo(50502, $this->connection, "reader-{$this->tag}");
        $this->restrictToPoller($contactId, $visible);

        $pollers = $this->request('GET', self::ENDPOINT . '/pollers')->toArray()['member'];
        self::assertSame([$visible], array_column((array) $pollers, 'id'));

        $this->request('GET', self::ENDPOINT . "/{$visible}", ['query' => self::PERIOD]);
        self::assertResponseIsSuccessful();

        $this->request('GET', self::ENDPOINT . "/{$hidden}", ['query' => self::PERIOD]);
        self::assertResponseStatusCodeSame(404);
    }

    private function insertPoller(string $name): int
    {
        $this->connection->insert('nagios_server', [
            'name' => "{$name}-{$this->tag}",
            'localhost' => '0',
            'ns_activate' => '1',
            'is_default' => '0',
            'ns_ip_address' => '192.0.2.1',
            'uid' => random_int(300_000_000_000_000, 399_999_999_999_999),
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function restrictToPoller(int $contactId, int $pollerId): void
    {
        $this->connection->insert('acl_resources', ['acl_res_name' => "scope-{$this->tag}", 'acl_res_alias' => "scope-{$this->tag}", 'acl_res_activate' => '1']);
        $resourceId = (int) $this->connection->lastInsertId();
        $groupId = $this->connection->fetchOne('SELECT acl_group_id FROM acl_group_contacts_relations WHERE contact_contact_id = ?', [$contactId]);
        self::assertIsNumeric($groupId);
        $this->connection->insert('acl_res_group_relations', ['acl_res_id' => $resourceId, 'acl_group_id' => (int) $groupId]);
        $this->connection->insert('acl_resources_poller_relations', ['acl_res_id' => $resourceId, 'poller_id' => $pollerId]);
    }
}
