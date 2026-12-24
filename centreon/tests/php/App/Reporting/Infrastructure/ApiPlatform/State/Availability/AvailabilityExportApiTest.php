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

namespace Tests\App\Reporting\Infrastructure\ApiPlatform\State\Availability;

use Tests\App\Reporting\Infrastructure\ApiPlatform\AvailabilityApiTestTrait;
use Tests\App\Reporting\Infrastructure\AvailabilityPages;
use Tests\App\Shared\ApiTestCase;

/**
 * GET /reporting/availability/{resource}/export: a report as a CSV file.
 */
final class AvailabilityExportApiTest extends ApiTestCase
{
    use AvailabilityApiTestTrait;
    private const CSV = ['headers' => ['Accept' => 'text/csv']];

    public function testItRefusesAnAnonymousRequest(): void
    {
        $this->request('GET', $this->url("hosts/{$this->ids['web01']}"), self::CSV);

        self::assertResponseStatusCodeSame(401);
    }

    public function testItRefusesAUserWithoutThePage(): void
    {
        $this->loginWithPages('rp-export-no-page', AvailabilityPages::HOST_GROUPS);

        $this->request('GET', $this->url("hosts/{$this->ids['web01']}"), self::CSV);

        self::assertResponseStatusCodeSame(403);
    }

    public function testAServiceIsNotExportedWithTheHostsPageOnly(): void
    {
        $this->loginWithPages('rp-export-hosts-only', AvailabilityPages::HOSTS);

        $this->request('GET', $this->url("hosts/{$this->ids['web01']}/services/{$this->ids['ping']}"), self::CSV);

        self::assertResponseStatusCodeSame(403);
    }

    public function testAHostIsExportedWithItsServicesAndItsDays(): void
    {
        $this->login('admin');

        $response = $this->request('GET', $this->url("hosts/{$this->ids['web01']}"), self::CSV);

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('content-type', 'text/csv; charset=UTF-8');
        self::assertSame(
            'attachment; filename=availability-host-rp-web-01-2026-11-02-2026-11-08.csv',
            $response->getHeaders()['content-disposition'][0],
        );
        $sections = $this->sections($response->getContent());
        self::assertSame([['Host', 'Start', 'End', 'Reported duration (s)'], ['rp-web-01', '2026-11-02T00:00:00+00:00', '2026-11-09T00:00:00+00:00', '604800']], $sections[0]);
        self::assertSame(
            [
                ['Status', 'Duration (s)', 'Percentage', 'Percentage of known time', 'Alerts'],
                ['up', '209600', '34.66', '95.45', '1'],
                ['down', '6400', '1.06', '2.91', '2'],
                ['unreachable', '3600', '0.6', '1.64', '1'],
                ['downtime', '36000', '5.95', '', ''],
                ['undetermined', '349200', '57.74', '', ''],
                ['Total', '604800', '', '', '4'],
            ],
            $sections[1],
        );
        self::assertSame(['Disk', 'Memory', 'Ping'], array_column(\array_slice($sections[2], 1), 0));
        self::assertSame('Ok % of known time', $sections[2][0][3]);
        self::assertSame(['2026-11-02', '2026-11-03', '2026-11-04'], array_column(\array_slice($sections[3], 1), 0));
    }

    public function testAGroupIsExportedWithTheMembersTheUserMaySeeOnly(): void
    {
        $this->login(self::VIEWER);

        $content = $this->request('GET', $this->url("service_groups/{$this->ids['sgMain']}"), self::CSV)->getContent();

        $sections = $this->sections($content);
        self::assertSame([['Host', 'Service'], ['rp-web-01', 'Ping']], array_map(
            static fn (array $row): array => \array_slice($row, 0, 2),
            $sections[2],
        ));
        self::assertStringNotContainsString('Disk', $content);
        self::assertStringNotContainsString('Load', $content);
    }

    public function testAHostGroupAndAServiceAreExported(): void
    {
        $this->login('admin');

        $hostGroup = $this->sections($this->request('GET', $this->url("host_groups/{$this->ids['hgWeb']}"), self::CSV)->getContent());
        $service = $this->sections($this->request('GET', $this->url("hosts/{$this->ids['web01']}/services/{$this->ids['ping']}"), self::CSV)->getContent());

        self::assertSame(['rp-db-01', 'rp-web-01', 'rp-web-02'], array_column(\array_slice($hostGroup[2], 1), 0));
        self::assertSame(['rp-web-01', 'Ping'], \array_slice($service[0][1], 0, 2));
        // a service has no member: its days follow its availability
        self::assertSame('Day', $service[2][0][0]);
    }

    public function testADayArchivedInAnotherTimeZoneIsDatedInTheOneOfThePlatform(): void
    {
        $this->connection->executeStatement('DELETE FROM ' . $this->realTime('log_archive_host'));
        $this->archiveHostDay($this->ids['web01'], self::day('2026-11-02') - 3_600, ['up' => 86_400]);
        $this->login('admin');

        $content = $this->request('GET', $this->url("hosts/{$this->ids['web01']}"), self::CSV)->getContent();

        self::assertStringContainsString("\n2026-11-02;86400", $content);
        self::assertStringNotContainsString("\n2026-11-01", $content);
    }

    public function testANameWithASlashIsExported(): void
    {
        $this->connection->update('host', ['host_name' => 'srv/01'], ['host_id' => $this->ids['web01']]);
        $this->login('admin');

        $response = $this->request('GET', $this->url("hosts/{$this->ids['web01']}"), self::CSV);

        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('/', $response->getHeaders()['content-disposition'][0]);
    }

    public function testAResourceOutOfTheUsersAccessIsNotFound(): void
    {
        $this->login(self::VIEWER);

        $this->request('GET', $this->url("hosts/{$this->ids['db01']}"), self::CSV);

        self::assertResponseStatusCodeSame(404);
    }

    public function testANameASpreadsheetWouldComputeIsQuotedOut(): void
    {
        $this->connection->update('host', ['host_name' => '=HYPERLINK("x")'], ['host_id' => $this->ids['web01']]);
        $this->login('admin');

        $sections = $this->sections($this->request('GET', $this->url("hosts/{$this->ids['web01']}"), self::CSV)->getContent());

        self::assertSame("'=HYPERLINK(\"x\")", $sections[0][1][0]);
    }

    public function testABrowserDownloadsTheFile(): void
    {
        $this->login('admin');

        $this->request('GET', $this->url("hosts/{$this->ids['web01']}"), ['headers' => ['Accept' => 'text/html,application/xhtml+xml,*/*;q=0.8']]);

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('content-type', 'text/csv; charset=UTF-8');
    }

    private function url(string $resource): string
    {
        return "/api/reporting/availability/{$resource}/export" . self::week();
    }

    /**
     * @return list<list<list<string>>>
     */
    private function sections(string $csv): array
    {
        $sections = [];
        $section = [];
        foreach (explode("\n", rtrim($csv, "\n")) as $line) {
            if ($line === '') {
                $sections[] = $section;
                $section = [];

                continue;
            }
            $row = array_map(strval(...), str_getcsv($line, ';', '"', ''));
            $section[] = $row;
        }
        $sections[] = $section;

        return $sections;
    }
}
