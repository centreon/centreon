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
 * GET /reporting/availability/hosts/{hostId}, its services and its days.
 */
final class HostAvailabilityApiTest extends ApiTestCase
{
    use AvailabilityApiTestTrait;
    private const WEB01 = [
        ['up', 209_600, 34.66, 95.45, 1],
        ['down', 6_400, 1.06, 2.91, 2],
        ['unreachable', 3_600, 0.6, 1.64, 1],
        ['downtime', 36_000, 5.95, null, null],
        ['undetermined', 349_200, 57.74, null, null],
    ];

    public function testItRefusesAnAnonymousRequest(): void
    {
        $this->request('GET', $this->url('web01'));

        self::assertResponseStatusCodeSame(401);
    }

    public function testItRefusesAUserWithoutTheHostsPage(): void
    {
        $this->loginWithPages('rp-no-page', [...AvailabilityPages::SERVICES, ...AvailabilityPages::HOST_GROUPS]);

        foreach (['', '/days'] as $suffix) {
            $this->request('GET', $this->url('web01', $suffix));

            self::assertResponseStatusCodeSame(403, $suffix);
            self::assertJsonContains(['message' => 'You are not allowed to report on hosts']);
        }
    }

    public function testTheServicesOfTheHostNeedTheHostsOrTheServicesPage(): void
    {
        $this->loginWithPages('rp-groups-only', [...AvailabilityPages::HOST_GROUPS, ...AvailabilityPages::SERVICE_GROUPS]);

        $this->request('GET', $this->url('web01', '/services'));

        self::assertResponseStatusCodeSame(403);
    }

    public function testItReportsAsTheLegacyPageComputedIt(): void
    {
        $this->login('admin');

        $body = $this->request('GET', $this->url('web01'))->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame($this->ids['web01'], $body['id']);
        self::assertSame('rp-web-01', $body['name']);
        self::assertSame(
            ['start' => '2026-11-02T00:00:00+00:00', 'end' => '2026-11-09T00:00:00+00:00', 'timezone' => 'UTC', 'preset' => null, 'reported_duration' => 604_800],
            self::objectAt($body, 'period'),
        );
        self::assertSame(self::WEB01, self::statuses($body));
        self::assertSame(4, $body['total_alerts']);
    }

    public function testTheAverageServiceIsTheAverageOfTheServicesOfTheHost(): void
    {
        $this->login('admin');

        $services = $this->request('GET', $this->url('web01'))->toArray()['services'];

        // Ping, Disk, and Memory through the host group
        self::assertSame(3, self::at($services, 'count'));
        self::assertSame(
            [
                ['ok', 55_467, 9.17, 64.2, 1],
                ['warning', 28_800, 4.76, 33.33, 3],
                ['critical', 2_133, 0.35, 2.47, 2],
                ['unknown', 0, 0.0, 0.0, 0],
                ['downtime', 0, 0.0, null, null],
                ['undetermined', 518_400, 85.71, null, null],
            ],
            self::statuses($services),
        );
        self::assertSame(6, self::at($services, 'total_alerts'));
    }

    public function testARestrictedUserReportsOnTheHostsAndServicesTheyMaySeeOnly(): void
    {
        $this->login(self::VIEWER);

        $body = $this->request('GET', $this->url('web01'))->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame(self::WEB01, self::statuses($body));
        // Disk is out of their access: neither counted nor averaged
        self::assertSame(2, self::at($body, 'services', 'count'));
        self::assertSame(
            [
                ['ok', 83_200, 13.76, 96.3, 1],
                ['warning', 0, 0.0, 0.0, 0],
                ['critical', 3_200, 0.53, 3.7, 2],
                ['unknown', 0, 0.0, 0.0, 0],
                ['downtime', 0, 0.0, null, null],
                ['undetermined', 518_400, 85.71, null, null],
            ],
            self::statuses(self::at($body, 'services')),
        );
    }

    public function testAHostOutOfTheUsersAccessIsNotFoundAsAnUnknownOne(): void
    {
        $this->login(self::VIEWER);

        $forbidden = $this->request('GET', $this->url('db01'));
        self::assertResponseStatusCodeSame(404);
        $unknown = $this->request('GET', '/api/reporting/availability/hosts/999999' . self::week());
        self::assertResponseStatusCodeSame(404);

        self::assertSame($unknown->toArray(false), $forbidden->toArray(false));
        self::assertSame('Host not found', $forbidden->toArray(false)['message']);
    }

    public function testAHostTemplateIsNotFound(): void
    {
        $templateId = $this->insertHost('rp-template', template: true);
        $this->login('admin');

        $this->request('GET', "/api/reporting/availability/hosts/{$templateId}" . self::week());

        self::assertResponseStatusCodeSame(404);
    }

    public function testTheReadAndWriteAccessToThePageGrantsTheReportToo(): void
    {
        $accessGroupId = $this->loginWithPages('rp-editor', AvailabilityPages::HOSTS, AvailabilityPages::READ_WRITE);
        $this->grantHost($accessGroupId, $this->ids['web02']);

        $body = $this->request('GET', $this->url('web02'))->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame(
            [
                ['up', 0, 0.0, 0.0, 0],
                ['down', 0, 0.0, 0.0, 0],
                ['unreachable', 0, 0.0, 0.0, 0],
                ['downtime', 0, 0.0, null, null],
                ['undetermined', 604_800, 100.0, null, null],
            ],
            self::statuses($body),
        );
        // no service to average: undetermined
        self::assertSame(0, self::at($body, 'services', 'count'));
        self::assertSame(100.0, self::statuses(self::at($body, 'services'))[5][2]);
    }

    public function testTheServicesOfTheHostAreListedAndSorted(): void
    {
        $this->login('admin');

        $members = self::members($this->request('GET', $this->url('web01', '/services') . '&sort[warning]=desc')->toArray());

        self::assertResponseIsSuccessful();
        self::assertSame(['Disk', 'Memory', 'Ping'], array_column($members, 'name'));
        self::assertSame(['id' => $this->ids['web01'], 'name' => 'rp-web-01'], self::objectAt($members[0], 'host'));
        self::assertSame(
            [
                ['ok', 166_400, 27.51, 96.3, 1],
                ['warning', 0, 0.0, 0.0, 0],
                ['critical', 6_400, 1.06, 3.7, 2],
                ['unknown', 0, 0.0, 0.0, 0],
                ['downtime', 0, 0.0, null, null],
                ['undetermined', 432_000, 71.43, null, null],
            ],
            self::statuses($members[2]),
        );
    }

    public function testTheServicesOfTheHostAreFilteredAndPaged(): void
    {
        $this->login('admin');

        $body = $this->request('GET', $this->url('web01', '/services') . '&name[lk]=i&sort[name]=asc&page=2&itemsPerPage=1')->toArray();

        self::assertResponseIsSuccessful();
        // Disk and Ping hold an "i"
        self::assertSame(2, $body['totalItems']);
        self::assertSame(['Ping'], array_column(self::members($body), 'name'));
    }

    public function testARestrictedUserListsTheServicesTheyMaySeeOnly(): void
    {
        $this->login(self::VIEWER);

        $body = $this->request('GET', $this->url('web01', '/services'))->toArray();

        self::assertSame(['Memory', 'Ping'], array_column(self::members($body), 'name'));
        self::assertSame(2, $body['totalItems']);
    }

    public function testTheServicesOfTheHostAreListedWithTheServicesPageOnly(): void
    {
        $accessGroupId = $this->loginWithPages('rp-services-only', AvailabilityPages::SERVICES);
        $this->grantHost($accessGroupId, $this->ids['web01']);
        $this->grantService($accessGroupId, $this->ids['web01'], $this->ids['disk']);

        $body = $this->request('GET', $this->url('web01', '/services'))->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame(['Disk'], array_column(self::members($body), 'name'));
    }

    public function testTheServicesOfTheHostAreListedWithTheHostsPageOnly(): void
    {
        $accessGroupId = $this->loginWithPages('rp-hosts-only', AvailabilityPages::HOSTS);
        $this->grantHost($accessGroupId, $this->ids['web01']);
        $this->grantService($accessGroupId, $this->ids['web01'], $this->ids['disk']);

        $body = $this->request('GET', $this->url('web01', '/services'))->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame(['Disk'], array_column(self::members($body), 'name'));
    }

    public function testItRefusesASortOnAnUnknownField(): void
    {
        $this->login('admin');

        $this->request('GET', $this->url('web01', '/services') . '&sort[up]=asc');

        self::assertResponseStatusCodeSame(400);
    }

    public function testTheServicesOfAHostOutOfTheUsersAccessAreNotFound(): void
    {
        $this->login(self::VIEWER);

        $this->request('GET', $this->url('db01', '/services'));

        self::assertResponseStatusCodeSame(404);
    }

    public function testTheDaysAreTheArchivedReportingDaysOfThePeriod(): void
    {
        $this->login('admin');

        $days = self::members($this->request('GET', $this->url('web01', '/days'))->toArray());

        self::assertResponseIsSuccessful();
        self::assertSame(['2026-11-02', '2026-11-03', '2026-11-04'], array_column($days, 'date'));
        self::assertSame('2026-11-04T00:00:00+00:00', $days[2]['start']);
        self::assertSame('2026-11-05T00:00:00+00:00', $days[2]['end']);
        // as archived: the undetermined hour is the archived one
        self::assertSame(
            [
                ['up', 43_200, 50.0, 92.31, 0],
                ['down', 0, 0.0, 0.0, 0],
                ['unreachable', 3_600, 4.17, 7.69, 1],
                ['downtime', 36_000, 41.67, null, null],
                ['undetermined', 3_600, 4.17, null, null],
            ],
            self::statuses($days[2]),
        );
    }

    public function testADayArchivedInAnotherTimeZoneIsDatedInTheOneOfThePlatform(): void
    {
        $this->connection->executeStatement('DELETE FROM ' . $this->realTime('log_archive_host'));
        $this->archiveHostDay($this->ids['web01'], self::day('2026-11-02') - 3_600, ['up' => 86_400]);
        $this->login('admin');

        $days = self::members($this->request('GET', $this->url('web01', '/days'))->toArray());

        self::assertSame(['2026-11-02'], array_column($days, 'date'));
        self::assertSame('2026-11-01T23:00:00+00:00', $days[0]['start']);
    }

    public function testTheDaysLeaveOutTheDaysThatAreNotReported(): void
    {
        $this->setReportingSettings(['Tuesday', 'Wednesday']);
        $this->login('admin');

        $days = self::members($this->request('GET', $this->url('web01', '/days'))->toArray());

        self::assertSame(['2026-11-03', '2026-11-04'], array_column($days, 'date'));
    }

    public function testTheDaysOfAHostOutOfTheUsersAccessAreNotFound(): void
    {
        $this->login(self::VIEWER);

        $this->request('GET', $this->url('db01', '/days'));

        self::assertResponseStatusCodeSame(404);
    }

    public function testOnlyTheReportingDaysAreReported(): void
    {
        // Monday to Wednesday hold the archive; Thursday to Sunday are not reported
        $this->setReportingSettings(['Monday', 'Tuesday', 'Wednesday']);
        $this->login('admin');

        $body = $this->request('GET', $this->url('web01'))->toArray();

        self::assertSame(259_200, self::at($body, 'period', 'reported_duration'));
        self::assertSame(
            [
                ['up', 209_600, 80.86, 95.45, 1],
                ['down', 6_400, 2.47, 2.91, 2],
                ['unreachable', 3_600, 1.39, 1.64, 1],
                ['downtime', 36_000, 13.89, null, null],
                ['undetermined', 3_600, 1.39, null, null],
            ],
            self::statuses($body),
        );
    }

    private function url(string $host, string $suffix = ''): string
    {
        return "/api/reporting/availability/hosts/{$this->ids[$host]}{$suffix}" . self::week();
    }
}
