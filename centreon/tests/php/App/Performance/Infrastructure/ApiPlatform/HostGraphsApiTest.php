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

use Webmozart\Assert\Assert;

/**
 * The requests the graphs of one host are drawn from (Monitoring > Performances > Graphs > host), as the page sends
 * them: every page of the metrics of the host, by its id or its exact name, then the series and the status bar of
 * each of its services. Each caller only gets the services and metrics they may see, hidden ones never, and a host
 * they may not see answers exactly as one that does not exist.
 *
 * On top of the shared fixtures, host A has a "secret" service whose only metric is hidden, and two virtual metrics
 * on its ping service, one of them hidden.
 */
final class HostGraphsApiTest extends PerformanceApiTestCase
{
    private const STATUS_HISTORY = '/api/monitoring/performance/status_history';
    private const SERVICE_SECRET = 990205;
    private const UNKNOWN_HOST_ID = 990199;

    protected function setUp(): void
    {
        parent::setUp();

        $this->realTimeConnection->insert('index_data', [
            'host_id' => self::HOST_A,
            'host_name' => "perf-a-{$this->tag}",
            'service_id' => self::SERVICE_SECRET,
            'service_description' => 'secret',
            'hidden' => '0',
        ]);
        $this->serviceIds['a-secret'] = (int) $this->realTimeConnection->lastInsertId();
        $this->realTimeConnection->insert('metrics', [
            'index_id' => $this->serviceIds['a-secret'],
            'metric_name' => 'token',
            'unit_name' => '',
            'hidden' => '1',
        ]);
        $this->metricIds['a-secret-token'] = (int) $this->realTimeConnection->lastInsertId();

        foreach (['0' => 'rta_avg', '1' => 'rta_hidden'] as $hidden => $name) {
            $this->connection->insert('virtual_metrics', [
                'index_id' => $this->serviceIds['a-ping'],
                'vmetric_name' => $name,
                'def_type' => '0',
                'rpn_function' => 'rta,2,/',
                'unit_name' => 'ms',
                'hidden' => (string) $hidden,
                'vmetric_activate' => '1',
            ]);
        }
    }

    public function testAnAdminGetsOneGraphPerServiceOfTheHostWithoutHiddenMetrics(): void
    {
        $this->login();
        $expected = [
            [self::HOST_A, $this->serviceIds['a-disk'], 'disk', 'used'],
            [self::HOST_A, $this->serviceIds['a-ping'], 'ping', 'pl'],
            [self::HOST_A, $this->serviceIds['a-ping'], 'ping', 'rta'],
        ];

        // the secret service has no metric left: it has no graph; nor do the hidden ping metric and virtual metrics
        self::assertSame($expected, $this->graphsOf(['host_id' => ['in' => [self::HOST_A]]]));
        self::assertSame($expected, $this->graphsOf(['resource' => ['in' => ["perf-a-{$this->tag}"]]]));

        // a hidden service draws nothing, as an unknown host
        self::assertSame([], $this->graphsOf(['host_id' => ['in' => [self::HOST_HIDDEN]]]));
    }

    public function testTheMetricsOfAHostAreListedPageByPageWithTheTotalOfAllPages(): void
    {
        $this->login();
        $query = ['host_id' => ['in' => [self::HOST_A]], 'itemsPerPage' => 2];

        $first = $this->request('GET', self::METRICS, ['query' => $query + ['page' => 1]])->toArray();
        $second = $this->request('GET', self::METRICS, ['query' => $query + ['page' => 2]])->toArray();

        self::assertSame(3, $first['totalItems']);
        self::assertSame(3, $second['totalItems']);
        Assert::isList($first['member']);
        Assert::isList($second['member']);
        self::assertSame(
            [$this->metricIds['a-disk-used'], $this->metricIds['a-ping-pl'], $this->metricIds['a-ping-rta']],
            array_column([...$first['member'], ...$second['member']], 'id'),
        );
    }

    /**
     * The user is granted ping on host A, not disk: host A shows the graph of ping only, by its id as by its name, and
     * neither the series nor the status bar of disk can be drawn.
     */
    public function testARestrictedUserGetsOnlyTheGraphsOfTheServicesTheyMaySee(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING], [self::HOST_A, self::SERVICE_SECRET]]);
        $expected = [
            [self::HOST_A, $this->serviceIds['a-ping'], 'ping', 'pl'],
            [self::HOST_A, $this->serviceIds['a-ping'], 'ping', 'rta'],
        ];

        self::assertSame($expected, $this->graphsOf(['host_id' => ['in' => [self::HOST_A]]]));
        self::assertSame($expected, $this->graphsOf(['resource' => ['in' => ["perf-a-{$this->tag}"]]]));

        $this->request('GET', self::DATA, ['query' => $this->dataQuery([$this->metricIds['a-ping-rta'], $this->metricIds['a-ping-pl']])]);
        self::assertResponseIsSuccessful();
        $this->request('GET', self::STATUS_HISTORY, ['query' => $this->statusQuery($this->serviceIds['a-ping'])]);
        self::assertResponseIsSuccessful();

        // granted, the secret service still has no metric to draw
        $this->request('GET', self::DATA, ['query' => $this->dataQuery([$this->metricIds['a-secret-token']])]);
        self::assertResponseStatusCodeSame(422);
        $this->request('GET', self::DATA, ['query' => $this->dataQuery([$this->metricIds['a-disk-used']])]);
        self::assertResponseStatusCodeSame(422);
        $this->request('GET', self::STATUS_HISTORY, ['query' => $this->statusQuery($this->serviceIds['a-disk'])]);
        self::assertResponseStatusCodeSame(422);
    }

    /**
     * Host B is only granted through a row for the host alone, which grants none of its services: by its id or by its
     * name, it answers exactly as a host that does not exist, telling nothing of its existence.
     */
    public function testAHostTheUserMayNotSeeAnswersExactlyAsAnUnknownOne(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING], [self::HOST_B, null]]);

        $unknown = $this->listingOf(['host_id' => ['in' => [self::UNKNOWN_HOST_ID]]]);
        self::assertSame(['member' => [], 'totalItems' => 0], $unknown);

        self::assertSame($unknown, $this->listingOf(['host_id' => ['in' => [self::HOST_B]]]));
        self::assertSame($unknown, $this->listingOf(['resource' => ['in' => ["perf-b-{$this->tag}"]]]));
        self::assertSame($unknown, $this->listingOf(['resource' => ['in' => ["unknown-{$this->tag}"]]]));
    }

    /**
     * The metrics of the host as the page groups them into graphs, one per performance service.
     *
     * @param array<string, mixed> $hostFilter
     *
     * @return list<array{mixed, mixed, mixed, mixed}> host id, performance service id, service name and metric name of
     *                                                 each metric
     */
    private function graphsOf(array $hostFilter): array
    {
        $graphs = [];
        foreach ($this->members(self::METRICS, $hostFilter + ['page' => 1, 'itemsPerPage' => 100]) as $metric) {
            $graphs[] = [$metric['host_id'], $metric['performance_service_id'], $metric['service_name'], $metric['name']];
        }

        return $graphs;
    }

    /**
     * What the page reads of a page of metrics: the metrics and the total.
     *
     * @param array<string, mixed> $hostFilter
     *
     * @return array{member: mixed, totalItems: mixed}
     */
    private function listingOf(array $hostFilter): array
    {
        $response = $this->request('GET', self::METRICS, ['query' => $hostFilter + ['page' => 1, 'itemsPerPage' => 100]]);
        self::assertResponseIsSuccessful();
        $body = $response->toArray();

        return ['member' => $body['member'] ?? null, 'totalItems' => $body['totalItems'] ?? null];
    }

    /**
     * @param list<int> $metricIds
     *
     * @return array<string, mixed>
     */
    private function dataQuery(array $metricIds): array
    {
        return ['metric_id' => $metricIds, 'start' => self::START, 'end' => self::END];
    }

    /**
     * @return array<string, mixed>
     */
    private function statusQuery(int $serviceId): array
    {
        return ['performance_service_id' => [$serviceId], 'start' => self::START, 'end' => self::END];
    }
}
