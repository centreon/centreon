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
 * The requests behind the graphs of a host: a caller gets only what they may see, a hidden host answers as unknown.
 * Fixtures on top of the parent's: host A's "secret" service has only a hidden metric, hosts C and D are named alike,
 * host E accented.
 */
final class HostGraphsApiTest extends PerformanceApiTestCase
{
    private const STATUS_HISTORY = '/api/monitoring/performance/status_history';
    private const HOST_C = 990106;
    private const HOST_D = 990107;
    private const HOST_E = 990108;
    private const SERVICE_SECRET = 990205;
    private const UNKNOWN_HOST_ID = 990199;
    private const UNKNOWN_ID = 999999999;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedService('a-secret', self::HOST_A, "perf-a-{$this->tag}", self::SERVICE_SECRET, 'secret', ['token' => '1']);
        $this->seedService('c-ping', self::HOST_C, "perf-c-{$this->tag}", self::SERVICE_PING, 'ping', ['rta' => '0']);
        $this->seedService('d-ping', self::HOST_D, mb_strtoupper("perf-c-{$this->tag}") . ' ', self::SERVICE_PING, 'ping', ['rta' => '0']);
        $this->seedService('e-ping', self::HOST_E, "hôte-{$this->tag}", self::SERVICE_PING, 'ping', ['rta' => '0']);
    }

    public function testAnAdminGetsOneGraphPerServiceOfTheHostWithoutHiddenMetrics(): void
    {
        $this->login();
        $expected = [
            [self::HOST_A, $this->serviceIds['a-disk'], 'disk', 'used'],
            [self::HOST_A, $this->serviceIds['a-ping'], 'ping', 'pl'],
            [self::HOST_A, $this->serviceIds['a-ping'], 'ping', 'rta'],
        ];

        // neither the hidden metric of ping nor the secret service, whose only metric is hidden, is listed
        self::assertSame($expected, $this->graphsOf(['host_id' => ['in' => [self::HOST_A]]]));
        self::assertSame($expected, $this->graphsOf(['resource' => ['in' => ["perf-a-{$this->tag}"]]]));
        self::assertSame(3, $this->listingOf(['host_id' => ['in' => [self::HOST_A]]])['totalItems']);

        // a service hidden from graphs draws nothing, by its host's id or name
        self::assertSame([], $this->graphsOf(['host_id' => ['in' => [self::HOST_HIDDEN]]]));
        self::assertSame([], $this->graphsOf(['resource' => ['in' => ["perf-hidden-{$this->tag}"]]]));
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
     * Granted ping and secret on host A and ping on the hidden host, the user gets the graph of ping alone, by id as by
     * name and in the total, and is refused the series and status bars of the others.
     */
    public function testARestrictedUserGetsOnlyTheGraphsOfTheServicesTheyMaySee(): void
    {
        $this->loginAsUser(
            withGraphsMenu: true,
            grantedPairs: [[self::HOST_A, self::SERVICE_PING], [self::HOST_A, self::SERVICE_SECRET], [self::HOST_HIDDEN, self::SERVICE_PING]],
        );
        $expected = [
            [self::HOST_A, $this->serviceIds['a-ping'], 'ping', 'pl'],
            [self::HOST_A, $this->serviceIds['a-ping'], 'ping', 'rta'],
        ];

        self::assertSame($expected, $this->graphsOf(['host_id' => ['in' => [self::HOST_A]]]));
        self::assertSame($expected, $this->graphsOf(['resource' => ['in' => ["perf-a-{$this->tag}"]]]));
        self::assertSame(2, $this->listingOf(['host_id' => ['in' => [self::HOST_A]]])['totalItems']);
        self::assertSame(2, $this->listingOf(['resource' => ['in' => ["perf-a-{$this->tag}"]]])['totalItems']);

        // granted, hidden from graphs all the same
        $empty = ['member' => [], 'totalItems' => 0];
        self::assertSame($empty, $this->listingOf(['host_id' => ['in' => [self::HOST_HIDDEN]]]));
        self::assertSame($empty, $this->listingOf(['resource' => ['in' => ["perf-hidden-{$this->tag}"]]]));

        $this->request('GET', self::DATA, ['query' => $this->dataQuery($this->metricIds['a-ping-rta'])]);
        self::assertResponseIsSuccessful();
        $this->request('GET', self::STATUS_HISTORY, ['query' => $this->statusQuery($this->serviceIds['a-ping'])]);
        self::assertResponseIsSuccessful();

        foreach (['a-ping-secret', 'a-secret-token', 'a-disk-used', 'hidden-rta'] as $metric) {
            $this->request('GET', self::DATA, ['query' => $this->dataQuery($this->metricIds[$metric])]);
            self::assertResponseStatusCodeSame(422, $metric);
        }
        // no status bar for secret, whose only metric is hidden, for the hidden service, or for disk, not granted
        foreach (['a-secret', 'a-disk', 'hidden'] as $service) {
            $this->request('GET', self::STATUS_HISTORY, ['query' => $this->statusQuery($this->serviceIds[$service])]);
            self::assertResponseStatusCodeSame(422, $service);
        }
    }

    /**
     * Hosts C and D answer to one name, but the user may only see C: the name finds C alone, in the total too.
     */
    public function testARestrictedUserGetsOnlyTheHostTheyMaySeeAmongHostsSharingAName(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_C, self::SERVICE_PING]]);
        $expected = [[self::HOST_C, $this->serviceIds['c-ping'], 'ping', 'rta']];

        foreach (["perf-c-{$this->tag}", mb_strtoupper("perf-c-{$this->tag}") . ' '] as $name) {
            self::assertSame($expected, $this->graphsOf(['resource' => ['in' => [$name]]]), $name);
            self::assertSame(1, $this->listingOf(['resource' => ['in' => [$name]]])['totalItems'], $name);
        }
        self::assertSame([], $this->graphsOf(['host_id' => ['in' => [self::HOST_D]]]));
    }

    /**
     * Host B, granted by a host-alone row that grants none of its services, and host C, not granted at all, answer by id
     * and by name, and for their series and status bars, exactly as unknown ones.
     */
    public function testAHostTheUserMayNotSeeAnswersExactlyAsAnUnknownOne(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING], [self::HOST_B, null]]);

        $unknown = $this->listingOf(['host_id' => ['in' => [self::UNKNOWN_HOST_ID]]]);
        self::assertSame(['member' => [], 'totalItems' => 0], $unknown);
        self::assertSame($unknown, $this->listingOf(['resource' => ['in' => ["unknown-{$this->tag}"]]]));

        foreach ([[self::HOST_B, "perf-b-{$this->tag}"], [self::HOST_C, "perf-c-{$this->tag}"]] as [$hostId, $hostName]) {
            self::assertSame($unknown, $this->listingOf(['host_id' => ['in' => [$hostId]]]), (string) $hostId);
            self::assertSame($unknown, $this->listingOf(['resource' => ['in' => [$hostName]]]), $hostName);
        }

        $unknownSeries = $this->refusal(self::DATA, $this->dataQuery(self::UNKNOWN_ID), self::UNKNOWN_ID);
        $unknownStatus = $this->refusal(self::STATUS_HISTORY, $this->statusQuery(self::UNKNOWN_ID), self::UNKNOWN_ID);
        foreach (['b-ping-rta', 'c-ping-rta'] as $metric) {
            $metricId = $this->metricIds[$metric];
            self::assertSame($unknownSeries, $this->refusal(self::DATA, $this->dataQuery($metricId), $metricId), $metric);
        }
        foreach (['b-ping', 'c-ping'] as $service) {
            $serviceId = $this->serviceIds[$service];
            self::assertSame($unknownStatus, $this->refusal(self::STATUS_HISTORY, $this->statusQuery($serviceId), $serviceId), $service);
        }
    }

    /**
     * A user in no access group has no menu right: every request is refused alike, whatever the host.
     */
    public function testAUserInNoAccessGroupIsRefusedAlikeWhateverTheHost(): void
    {
        $username = bin2hex(random_bytes(8));
        self::createApiUser($this->connection, $username, admin: false);
        $this->login($username);

        $filters = [
            ['host_id' => ['in' => [self::HOST_A]]],
            ['host_id' => ['in' => [self::UNKNOWN_HOST_ID]]],
            ['resource' => ['in' => ["perf-a-{$this->tag}"]]],
            ['resource' => ['in' => ["unknown-{$this->tag}"]]],
        ];
        $refusals = [];
        foreach ($filters as $filter) {
            $response = $this->request('GET', self::METRICS, ['query' => $filter + ['page' => 1, 'itemsPerPage' => 100]]);
            self::assertResponseStatusCodeSame(403);
            $refusals[] = $response->toArray(false);
        }

        self::assertCount(1, array_unique(array_map(serialize(...), $refusals)));
    }

    /**
     * Names are compared as the database collation does: wildcards are taken literally, while case, accents and
     * trailing spaces are ignored. Two hosts may therefore answer to one name: the page then asks for the host id.
     */
    public function testHostNamesAreComparedAsTheDatabaseDoes(): void
    {
        $this->login();

        self::assertSame([], $this->hostsNamed('perf-a-%'));
        self::assertSame([], $this->hostsNamed(str_replace('-', '_', "perf-a-{$this->tag}")));
        self::assertSame([self::HOST_A], $this->hostsNamed(mb_strtoupper("perf-a-{$this->tag}")));
        self::assertSame([self::HOST_A], $this->hostsNamed("perf-a-{$this->tag}  "));
        self::assertSame([self::HOST_E], $this->hostsNamed("hote-{$this->tag}"));
        self::assertSame([self::HOST_C, self::HOST_D], $this->hostsNamed("perf-c-{$this->tag}"));
    }

    /**
     * As in the picker, the host of the meta services lists their metrics, while business activities never have graphs.
     */
    public function testTheMetaServicesHostIsShownAndBusinessActivitiesAreNot(): void
    {
        $this->login();

        self::assertContains(
            $this->metricIds['meta-value'],
            array_column($this->members(self::METRICS, ['resource' => ['in' => ['_Module_Meta']], 'page' => 1, 'itemsPerPage' => 100]), 'id'),
        );
        self::assertSame([], $this->graphsOf(['resource' => ['in' => ['_Module_BAM_1']]]));
        self::assertSame([], $this->graphsOf(['host_id' => ['in' => [self::HOST_BAM]]]));
    }

    /**
     * @param array<string, string> $metrics metric names, each with its hidden flag
     */
    private function seedService(string $key, int $hostId, string $hostName, int $serviceId, string $description, array $metrics): void
    {
        $this->realTimeConnection->insert('index_data', [
            'host_id' => $hostId,
            'host_name' => $hostName,
            'service_id' => $serviceId,
            'service_description' => $description,
            'hidden' => '0',
        ]);
        $this->serviceIds[$key] = (int) $this->realTimeConnection->lastInsertId();

        foreach ($metrics as $name => $hidden) {
            $this->realTimeConnection->insert('metrics', [
                'index_id' => $this->serviceIds[$key],
                'metric_name' => $name,
                'unit_name' => '',
                'hidden' => $hidden,
            ]);
            $this->metricIds["{$key}-{$name}"] = (int) $this->realTimeConnection->lastInsertId();
        }
    }

    /**
     * The ids of the hosts whose metrics a name finds, in the order of the API.
     *
     * @return list<mixed>
     */
    private function hostsNamed(string $name): array
    {
        return array_values(array_unique(array_column(
            $this->members(self::METRICS, ['resource' => ['in' => [$name]], 'page' => 1, 'itemsPerPage' => 100]),
            'host_id',
        )));
    }

    /**
     * One row per metric listed for the host, with the fields the page groups graphs by.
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
     * The body of a refused request, the id it names replaced so that refusals of different ids can be compared.
     *
     * @param array<string, mixed> $query
     *
     * @return array<mixed>
     */
    private function refusal(string $endpoint, array $query, int $id): array
    {
        $response = $this->request('GET', $endpoint, ['query' => $query]);
        self::assertResponseStatusCodeSame(422);
        $body = $response->toArray(false);
        array_walk_recursive($body, static function (mixed &$value) use ($id): void {
            if (is_string($value)) {
                $value = str_replace((string) $id, 'ID', $value);
            }
        });

        return $body;
    }

    /**
     * @return array<string, mixed>
     */
    private function dataQuery(int $metricId): array
    {
        return ['metric_id' => [$metricId], 'start' => self::START, 'end' => self::END];
    }

    /**
     * @return array<string, mixed>
     */
    private function statusQuery(int $serviceId): array
    {
        return ['performance_service_id' => [$serviceId], 'start' => self::START, 'end' => self::END];
    }
}
