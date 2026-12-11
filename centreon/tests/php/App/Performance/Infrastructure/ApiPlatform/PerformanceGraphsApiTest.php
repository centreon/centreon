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
 * Who may call the catalog and data operations, and which hosts, services and metrics each caller sees.
 */
final class PerformanceGraphsApiTest extends PerformanceApiTestCase
{
    public function testAnonymousCallsAreRejected(): void
    {
        $this->request('GET', self::HOSTS);
        self::assertResponseStatusCodeSame(401);
    }

    public function testEveryOperationRequiresTheGraphsMenuRight(): void
    {
        // resource access to host A ping, but no Monitoring > Performances > Graphs right
        $this->loginAsUser(withGraphsMenu: false, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);

        foreach ([self::HOSTS, self::SERVICES, self::METRICS] as $endpoint) {
            $this->request('GET', $endpoint);
            self::assertResponseStatusCodeSame(403, $endpoint);
        }
        $this->request('GET', self::DATA, ['query' => $this->dataQuery([$this->metricIds['a-ping-rta']])]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testAnAdminSeesEveryGraphedServiceButModuleAndHiddenOnes(): void
    {
        $this->login();

        self::assertSame(
            ["perf-a-{$this->tag}", "perf-b-{$this->tag}"],
            array_column($this->members(self::HOSTS, ['name' => ['lk' => $this->tag]]), 'name'),
        );
        self::assertSame(
            [$this->serviceIds['a-disk'], $this->serviceIds['a-ping'], $this->serviceIds['b-ping']],
            array_column($this->members(self::SERVICES, ['host_name' => ['lk' => $this->tag]]), 'id'),
        );
        // the meta service matches the name filter, yet is never listed
        self::assertSame([], $this->members(self::SERVICES, ['name' => ['lk' => "meta-{$this->tag}"]]));
    }

    /**
     * The user is granted ping on host A only. Ping has the same service id on host B, and host A has disk:
     * neither shows up anywhere, and no ACL row for a host alone grants its services.
     */
    public function testARestrictedUserSeesOnlyTheHostAndServicePairsGrantedToThem(): void
    {
        $this->loginAsUser(
            withGraphsMenu: true,
            grantedPairs: [[self::HOST_A, self::SERVICE_PING], [self::HOST_B, null]],
        );

        self::assertSame(
            [['id' => self::HOST_A, 'name' => "perf-a-{$this->tag}"]],
            $this->withoutJsonLd($this->members(self::HOSTS, ['name' => ['lk' => $this->tag]])),
        );
        self::assertSame(
            [[
                'id' => $this->serviceIds['a-ping'],
                'name' => 'ping',
                'host_id' => self::HOST_A,
                'host_name' => "perf-a-{$this->tag}",
                'service_id' => self::SERVICE_PING,
            ]],
            $this->withoutJsonLd($this->members(self::SERVICES, ['host_name' => ['lk' => $this->tag]])),
        );
        self::assertSame(
            [$this->metricIds['a-ping-pl'], $this->metricIds['a-ping-rta']],
            array_column($this->members(self::METRICS, ['host_name' => ['lk' => $this->tag]]), 'id'),
        );
    }

    public function testAUserWhoseGroupsGrantNoResourceSeesNothing(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: []);

        self::assertSame([], $this->members(self::HOSTS, ['name' => ['lk' => $this->tag]]));
        self::assertSame([], $this->members(self::METRICS, ['host_name' => ['lk' => $this->tag]]));

        $this->request('GET', self::DATA, ['query' => $this->dataQuery([$this->metricIds['a-ping-rta']])]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testMetricsAreFilteredByService(): void
    {
        $this->login();

        $metrics = $this->members(self::METRICS, ['performance_service_id' => ['in' => [$this->serviceIds['b-ping']]]]);

        self::assertSame(
            [[
                'id' => $this->metricIds['b-ping-rta'],
                'name' => 'rta',
                'unit' => 'ms',
                'performance_service_id' => $this->serviceIds['b-ping'],
                'host_id' => self::HOST_B,
                'host_name' => "perf-b-{$this->tag}",
                'service_id' => self::SERVICE_PING,
                'service_name' => 'ping',
            ]],
            $this->withoutJsonLd($metrics),
        );
    }

    public function testMetricsAreFilteredByIdAmongVisibleOnesOnly(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);

        self::assertSame(
            [$this->metricIds['a-ping-rta']],
            array_column(
                $this->members(self::METRICS, ['id' => ['in' => [$this->metricIds['a-ping-rta'], $this->metricIds['a-disk-used']]]]),
                'id',
            ),
        );
    }

    public function testAHostGroupTheUserMayNotSeeFiltersOnNothing(): void
    {
        $hostGroupId = 990301;
        $this->realTimeConnection->insert('resources', ['id' => self::HOST_A, 'parent_id' => 0, 'type' => 1, 'poller_id' => 1]);
        $resourceId = (int) $this->realTimeConnection->lastInsertId();
        $this->realTimeConnection->insert('tags', ['id' => $hostGroupId, 'type' => 1, 'name' => "perf-hg-{$this->tag}"]);
        $this->realTimeConnection->insert('resources_tags', ['tag_id' => (int) $this->realTimeConnection->lastInsertId(), 'resource_id' => $resourceId]);

        $filter = ['name' => ['lk' => $this->tag], 'hostgroup_id' => ['in' => [$hostGroupId]]];

        $this->login();
        self::assertSame([self::HOST_A], array_column($this->members(self::HOSTS, $filter), 'id'));

        // host A is granted, the host group is not: membership must not show through the filter
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);
        self::assertSame([], $this->members(self::HOSTS, $filter));
        self::assertSame([self::HOST_A], array_column($this->members(self::HOSTS, ['name' => ['lk' => $this->tag]]), 'id'));
    }

    public function testIdsSentWithKeysOfTheirOwnAreTakenAsAList(): void
    {
        $this->login();

        $this->request('GET', self::DATA, ['query' => [
            'metric_id' => [5 => (string) $this->metricIds['a-ping-rta']],
            'start' => self::START,
            'end' => self::END,
        ]]);
        self::assertResponseIsSuccessful();
        $this->request('GET', self::DATA, ['query' => [
            'metric_id' => [[(string) $this->metricIds['a-ping-rta']]],
            'start' => self::START,
            'end' => self::END,
        ]]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testLikeWildcardsInNamesAreTakenLiterally(): void
    {
        $this->login();

        self::assertSame([], $this->members(self::HOSTS, ['name' => ['lk' => "perf-_-{$this->tag}"]]));
        self::assertSame([], $this->members(self::HOSTS, ['name' => ['lk' => "perf%{$this->tag}"]]));
    }

    public function testIdFiltersRejectNonIntegers(): void
    {
        $this->login();

        $this->request('GET', self::METRICS, ['query' => ['host_id' => ['in' => ['1 OR 1=1']]]]);
        self::assertResponseStatusCodeSame(400);
    }

    public function testDataComesInTheOrderTheMetricsWereRequested(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);

        $response = $this->request(
            'GET',
            self::DATA,
            ['query' => $this->dataQuery([$this->metricIds['a-ping-pl'], $this->metricIds['a-ping-rta']])],
        );

        self::assertResponseIsSuccessful();
        $body = $response->toArray();
        self::assertSame(1000, $body['base']);
        // the window of a day in the 3 steps of FakeMetricSeriesReader
        self::assertSame(8 * 3600, $body['step']);
        Assert::isList($body['times']);
        self::assertCount(3, $body['times']);
        self::assertSame('2026-12-09T08:00:00+00:00', $body['times'][0]);
        Assert::isList($body['metrics']);
        self::assertSame(
            [$this->metricIds['a-ping-pl'], $this->metricIds['a-ping-rta']],
            array_column($body['metrics'], 'metric_id'),
        );
        $first = $body['metrics'][0];
        Assert::isArray($first);
        self::assertSame('pl', $first['metric']);
        self::assertSame('%', $first['unit']);
        self::assertSame("perf-a-{$this->tag}", $first['host_name']);
        self::assertSame('ping', $first['service_name']);
        // JSON has a single number type: 128.0 is sent as 128
        self::assertEquals([$this->metricIds['a-ping-pl'], null, $this->metricIds['a-ping-pl']], $first['data']);
        self::assertEquals(80, $first['warning_high_threshold']);
        Assert::isArray($first['ds_data']);
        self::assertSame('#2E68AA', $first['ds_data']['ds_color_line']);
    }

    /**
     * FakeMetricSeriesReader draws 08:00, 16:00 and 00:00 UTC: in Paris, the first two fall on 9 December, the last on
     * the 10th.
     */
    public function testTheSeriesAreResampledToTheIntervalAskedFor(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);
        $rta = $this->metricIds['a-ping-rta'];

        $response = $this->request('GET', self::DATA, ['query' => $this->dataQuery([$rta]) + [
            'interval' => '1d',
            'aggregation' => 'max',
            'timezone' => 'Europe/Paris',
        ]]);

        self::assertResponseIsSuccessful();
        $body = $response->toArray();
        self::assertSame(86400, $body['step']);
        self::assertSame(['2026-12-08T23:00:00+00:00', '2026-12-09T23:00:00+00:00'], $body['times']);
        Assert::isList($body['metrics']);
        Assert::isArray($body['metrics'][0]);
        self::assertEquals([$rta, $rta], $body['metrics'][0]['data']);
        // the statistics stay those of the full resolution
        self::assertEquals($rta, $body['metrics'][0]['average_value']);
    }

    public function testBucketsNoWiderThanTheStepsKeepTheSeriesAsTheyAre(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);
        $rta = $this->metricIds['a-ping-rta'];

        $response = $this->request('GET', self::DATA, ['query' => $this->dataQuery([$rta]) + ['interval' => '1h', 'aggregation' => 'min']]);

        self::assertResponseIsSuccessful();
        $body = $response->toArray();
        self::assertSame(8 * 3600, $body['step']);
        self::assertCount(3, (array) $body['times']);
    }

    public function testASingleBucketHasNoStep(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);

        // 9 and 10 December 2026 are in the week starting on Monday 7
        $response = $this->request('GET', self::DATA, ['query' => $this->dataQuery([$this->metricIds['a-ping-rta']]) + ['interval' => '1w']]);

        self::assertResponseIsSuccessful();
        $body = $response->toArray();
        self::assertSame(['2026-12-07T00:00:00+00:00'], $body['times']);
        // null values are left out of the output
        self::assertArrayNotHasKey('step', $body);
    }

    /**
     * Metric "b-ping-rta" exists but is not granted; 999999999 does not exist: the answers cannot be told apart.
     */
    public function testAHiddenMetricIsReportedExactlyAsAMissingOne(): void
    {
        $this->loginAsUser(withGraphsMenu: true, grantedPairs: [[self::HOST_A, self::SERVICE_PING]]);

        $hidden = $this->violations($this->dataQuery([$this->metricIds['b-ping-rta']]));
        $missing = $this->violations($this->dataQuery([999999999]));

        self::assertSame([['metric_id', "Metrics not found: {$this->metricIds['b-ping-rta']}."]], $hidden);
        self::assertSame([['metric_id', 'Metrics not found: 999999999.']], $missing);
    }

    public function testAMetricHiddenFromGraphsCannotBeDrawn(): void
    {
        $this->login();

        self::assertSame(
            [['metric_id', "Metrics not found: {$this->metricIds['a-ping-secret']}."]],
            $this->violations($this->dataQuery([$this->metricIds['a-ping-secret']])),
        );
    }

    /**
     * @param array<string, mixed> $query
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidDataQueries')]
    public function testAnInvalidDataQueryIsRejected(array $query, string $propertyPath): void
    {
        $this->login();

        $properties = array_map(
            static fn (string $path): string => (string) preg_replace('/\[\d+\]$/', '', $path),
            array_column($this->violations($query), 0),
        );

        self::assertContains($propertyPath, $properties);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidDataQueries(): iterable
    {
        yield 'no metric' => [['start' => self::START, 'end' => self::END], 'metric_id'];

        yield 'a metric as a string' => [['metric_id' => '1', 'start' => self::START, 'end' => self::END], 'metric_id'];

        yield 'a metric id that is not an integer' => [['metric_id' => ['1 OR 1=1'], 'start' => self::START, 'end' => self::END], 'metric_id'];

        yield 'too many metrics' => [['metric_id' => range(1, 301), 'start' => self::START, 'end' => self::END], 'metric_id'];

        yield 'no start' => [['metric_id' => [1], 'end' => self::END], 'start'];

        yield 'a start that is no date' => [['metric_id' => [1], 'start' => 'yesterday', 'end' => self::END], 'start'];

        yield 'an impossible date' => [['metric_id' => [1], 'start' => '2026-13-40T08:00:00Z', 'end' => self::END], 'start'];

        yield 'an end before the start' => [['metric_id' => [1], 'start' => self::END, 'end' => self::START], 'end'];

        yield 'a window over 400 days' => [['metric_id' => [1], 'start' => '2025-01-01T00:00:00Z', 'end' => self::END], 'end'];

        $valid = ['metric_id' => [1], 'start' => self::START, 'end' => self::END];

        yield 'an unknown interval' => [$valid + ['interval' => '2h'], 'interval'];

        yield 'intervals as a list' => [$valid + ['interval' => ['1h']], 'interval'];

        yield 'an unknown aggregation' => [$valid + ['aggregation' => 'sum'], 'aggregation'];

        yield 'aggregations as a list' => [$valid + ['aggregation' => ['max']], 'aggregation'];

        yield 'an unknown time zone' => [$valid + ['timezone' => 'Europe/Atlantis'], 'timezone'];

        yield 'time zones as a list' => [$valid + ['timezone' => ['UTC']], 'timezone'];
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
     * The violations of a rejected query, read from the platform's error body: one "[property] message" line each.
     *
     * @param array<string, mixed> $query
     *
     * @return list<array{string, string}> property path and message of each violation
     */
    private function violations(array $query): array
    {
        $response = $this->request('GET', self::DATA, ['query' => $query]);
        self::assertResponseStatusCodeSame(422);
        $message = $response->toArray(false)['message'] ?? null;
        Assert::string($message);

        $violations = [];
        foreach (array_filter(explode("\n", $message)) as $line) {
            // a property path may itself hold brackets, as "metric_id[0]" does
            Assert::regex($line, '/^\[(.+?)\] (.+)$/');
            preg_match('/^\[(.+?)\] (.+)$/', $line, $matches);
            $violations[] = [$matches[1], $matches[2]];
        }

        return $violations;
    }
}
