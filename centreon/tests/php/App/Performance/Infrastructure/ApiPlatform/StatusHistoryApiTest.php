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

namespace Tests\App\Performance\Infrastructure\ApiPlatform;

use App\Performance\Domain\Exception\TooManyStatusChangesException;
use App\Performance\Domain\Model\GraphService;
use App\Performance\Domain\Model\TimeWindow;
use App\Performance\Infrastructure\Dbal\DbalStatusHistoryReader;
use Symfony\Component\Clock\MockClock;
use Webmozart\Assert\Assert;

/**
 * The status history drawn under a chart: only for services the user may see, from their hard states.
 */
final class StatusHistoryApiTest extends PerformanceApiTestCase
{
    private const STATUS_HISTORY = '/api/monitoring/performance/status_history';
    private const HOUR = 3600;

    public function testTheHardStatesOfAGrantedServiceAreCutIntoSegments(): void
    {
        $start = (new \DateTimeImmutable(self::START))->getTimestamp();
        $this->seedLogs([
            [self::HOST_A, self::SERVICE_PING, $start - self::HOUR, 0, 1],
            [self::HOST_A, self::SERVICE_PING, $start + self::HOUR, 1, 0], // soft: not drawn
            [self::HOST_A, self::SERVICE_PING, $start + 3 * self::HOUR, 2, 1],
            [self::HOST_A, self::SERVICE_PING, $start + 5 * self::HOUR, 0, 1],
            [self::HOST_B, self::SERVICE_PING, $start + 2 * self::HOUR, 2, 1], // same service id, other host
        ]);
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);

        $response = $this->request('GET', self::STATUS_HISTORY, ['query' => $this->query([$this->serviceIds['a-ping']])]);
        self::assertResponseIsSuccessful();
        $services = $response->toArray()['services'] ?? null;
        Assert::isList($services);

        self::assertCount(1, $services);
        Assert::isArray($services[0]);
        $segments = $services[0]['segments'] ?? null;
        Assert::isList($segments);
        Assert::allIsArray($segments);
        /** @var list<array<string, mixed>> $segments */
        self::assertSame(
            [
                ['status' => 'ok', 'start' => '2026-12-09T08:00:00+00:00', 'end' => '2026-12-09T11:00:00+00:00'],
                ['status' => 'critical', 'start' => '2026-12-09T11:00:00+00:00', 'end' => '2026-12-09T13:00:00+00:00'],
                ['status' => 'ok', 'start' => '2026-12-09T13:00:00+00:00', 'end' => '2026-12-10T08:00:00+00:00'],
            ],
            $this->withoutJsonLd($segments),
        );
    }

    public function testTheStateBeforeTheWindowMayComeFromTheCurrentStateLoggedAtStartup(): void
    {
        $start = (new \DateTimeImmutable(self::START))->getTimestamp();
        // msg_type 8: the current state the engine logs when it starts
        $this->seedLogs([[self::HOST_A, self::SERVICE_PING, $start - self::HOUR, 1, 1, 8]]);
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);

        $response = $this->request('GET', self::STATUS_HISTORY, ['query' => $this->query([$this->serviceIds['a-ping']])]);
        self::assertResponseIsSuccessful();
        $services = $response->toArray()['services'] ?? null;
        Assert::isList($services);
        Assert::isArray($services[0]);
        $segments = $services[0]['segments'] ?? null;
        Assert::isList($segments);
        Assert::allIsArray($segments);

        /** @var list<array<string, mixed>> $segments */
        self::assertSame(
            [['status' => 'warning', 'start' => '2026-12-09T08:00:00+00:00', 'end' => '2026-12-10T08:00:00+00:00']],
            $this->withoutJsonLd($segments),
        );
    }

    public function testTooManyChangesAreRefusedRatherThanCutShort(): void
    {
        $start = (new \DateTimeImmutable(self::START))->getTimestamp();
        $this->seedLogs([
            [self::HOST_A, self::SERVICE_PING, $start + self::HOUR, 2, 1],
            [self::HOST_A, self::SERVICE_PING, $start + 2 * self::HOUR, 0, 1],
            [self::HOST_A, self::SERVICE_PING, $start + 3 * self::HOUR, 2, 1],
        ]);
        $reader = new DbalStatusHistoryReader($this->realTimeConnection, new MockClock(self::END), maxChanges: 2);
        $service = new GraphService($this->serviceIds['a-ping'], self::HOST_A, "perf-a-{$this->tag}", self::SERVICE_PING, 'ping');
        $window = new TimeWindow(new \DateTimeImmutable(self::START), new \DateTimeImmutable(self::END));

        $this->expectException(TooManyStatusChangesException::class);
        $reader->read([$service], $window);
    }

    public function testAServiceTheUserMayNotSeeIsReportedExactlyAsAMissingOne(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);

        $messages = [];
        foreach ([$this->serviceIds['a-disk'], $this->serviceIds['b-ping'], 999999999] as $serviceId) {
            $response = $this->request('GET', self::STATUS_HISTORY, ['query' => $this->query([$this->serviceIds['a-ping'], $serviceId])]);
            self::assertResponseStatusCodeSame(422);
            $message = $response->toArray(false)['message'] ?? null;
            Assert::string($message);
            $messages[] = str_replace((string) $serviceId, 'ID', $message);
        }

        self::assertSame(array_fill(0, 3, "[performance_service_id] Services not found: ID.\n"), $messages);
    }

    public function testItRequiresTheGraphsMenuRight(): void
    {
        $this->loginAsUser(withGraphsMenu: false, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);

        $this->request('GET', self::STATUS_HISTORY, ['query' => $this->query([$this->serviceIds['a-ping']])]);
        self::assertResponseStatusCodeSame(403);
    }

    /**
     * @param array<string, mixed> $query
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidQueries')]
    public function testAnInvalidQueryIsRejected(array $query): void
    {
        $this->login();

        $this->request('GET', self::STATUS_HISTORY, ['query' => $query + $this->query([$this->serviceIds['a-ping']])]);
        self::assertResponseStatusCodeSame(422);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidQueries(): iterable
    {
        yield 'no service' => [['performance_service_id' => []]];

        yield 'not an id' => [['performance_service_id' => ['1 OR 1=1']]];

        yield 'too many services' => [['performance_service_id' => array_map('strval', range(1, 301))]];

        yield 'end before start' => [['end' => '2026-12-01T00:00:00Z']];

        yield 'too long' => [['start' => '2020-01-01T00:00:00Z']];
    }

    /**
     * @param list<int> $serviceIds
     *
     * @return array<string, mixed>
     */
    private function query(array $serviceIds): array
    {
        return ['performance_service_id' => $serviceIds, 'start' => self::START, 'end' => self::END];
    }

    /**
     * @param list<array{0: int, 1: int, 2: int, 3: int, 4: int, 5?: int}> $logs host id, service id, time, status,
     *                                                                           type (1 = hard), message type (0 by default)
     */
    private function seedLogs(array $logs): void
    {
        foreach ($logs as $log) {
            [$hostId, $serviceId, $time, $status, $type] = $log;
            $this->realTimeConnection->insert('logs', [
                'ctime' => $time,
                'host_id' => $hostId,
                'service_id' => $serviceId,
                'instance_name' => 'Central',
                'msg_type' => $log[5] ?? 0,
                'status' => $status,
                'type' => $type,
                'output' => 'output',
            ]);
        }
    }
}
