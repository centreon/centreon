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
 * GET /reporting/availability/service_groups/{serviceGroupId}, its services and its days.
 */
final class ServiceGroupAvailabilityApiTest extends ApiTestCase
{
    use AvailabilityApiTestTrait;

    public function testItRefusesAnAnonymousRequest(): void
    {
        $this->request('GET', $this->url('sgMain'));

        self::assertResponseStatusCodeSame(401);
    }

    public function testItRefusesAUserWithoutTheServiceGroupsPage(): void
    {
        $this->loginWithPages('rp-no-sg-page', [...AvailabilityPages::SERVICES, ...AvailabilityPages::HOST_GROUPS]);

        foreach (['', '/services', '/days', '/export'] as $suffix) {
            $this->request('GET', $this->url('sgMain', $suffix), ['headers' => ['Accept' => '*/*']]);
            self::assertResponseStatusCodeSame(403, $suffix);
        }
    }

    public function testTheGroupIsItsAverageServiceCountingTheServicesWithoutArchive(): void
    {
        $this->login('admin');

        $body = $this->request('GET', $this->url('sgMain'))->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame('rp-sg-main', $body['name']);
        self::assertSame(3, $body['member_count']);
        self::assertSame(
            [
                ['ok', 55_467, 9.17, 48.15, 1],
                ['warning', 28_800, 4.76, 25.0, 3],
                ['critical', 2_133, 0.35, 1.85, 2],
                ['unknown', 28_800, 4.76, 25.0, 4],
                ['downtime', 0, 0.0, null, null],
                ['undetermined', 489_600, 80.95, null, null],
            ],
            self::statuses($body),
        );
        self::assertSame(10, $body['total_alerts']);
    }

    public function testARestrictedUserAveragesTheServicesTheyMaySeeOnly(): void
    {
        $this->login(self::VIEWER);

        $body = $this->request('GET', $this->url('sgMain'))->toArray();

        self::assertResponseIsSuccessful();
        // Disk and Load are out of their access
        self::assertSame(1, $body['member_count']);
        self::assertSame(
            [
                ['ok', 166_400, 27.51, 96.3, 1],
                ['warning', 0, 0.0, 0.0, 0],
                ['critical', 6_400, 1.06, 3.7, 2],
                ['unknown', 0, 0.0, 0.0, 0],
                ['downtime', 0, 0.0, null, null],
                ['undetermined', 432_000, 71.43, null, null],
            ],
            self::statuses($body),
        );
        self::assertSame(3, $body['total_alerts']);
    }

    public function testAGroupOutOfTheUsersAccessIsNotFoundAsAnUnknownOne(): void
    {
        $this->login(self::VIEWER);

        $forbidden = $this->request('GET', $this->url('sgHidden'));
        self::assertResponseStatusCodeSame(404);
        $unknown = $this->request('GET', '/api/reporting/availability/service_groups/999999' . self::week());
        self::assertResponseStatusCodeSame(404);

        self::assertSame($unknown->toArray(false), $forbidden->toArray(false));
        self::assertSame('Service group not found', $forbidden->toArray(false)['message']);
        foreach (['/services', '/days'] as $suffix) {
            $this->request('GET', $this->url('sgHidden', $suffix));
            self::assertResponseStatusCodeSame(404, $suffix);
        }
    }

    public function testTheServicesAreListedWithTheirHostAndSorted(): void
    {
        $this->login('admin');

        $members = self::members($this->request('GET', $this->url('sgMain', '/services') . '&sort[host.name]=asc&sort[name]=desc')->toArray());

        self::assertResponseIsSuccessful();
        self::assertSame([['rp-db-01', 'Load'], ['rp-web-01', 'Ping'], ['rp-web-01', 'Disk']], array_map(
            static fn (array $member): array => [self::at($member, 'host', 'name'), $member['name']],
            $members,
        ));
        self::assertSame(['unknown', 86_400, 14.29, 100.0, 4], self::statuses($members[0])[3]);
    }

    public function testARestrictedUserListsTheServicesTheyMaySeeOnly(): void
    {
        $this->login(self::VIEWER);

        $body = $this->request('GET', $this->url('sgMain', '/services'))->toArray();

        self::assertSame(1, $body['totalItems']);
        self::assertSame(['Ping'], array_column(self::members($body), 'name'));
    }

    public function testADisabledServiceIsNotAMember(): void
    {
        $this->connection->update('service', ['service_activate' => '0'], ['service_id' => $this->ids['disk']]);
        $this->login('admin');

        $body = $this->request('GET', $this->url('sgMain'))->toArray();

        self::assertSame(2, $body['member_count']);
    }

    public function testEachDayIsTheAverageOfTheServicesArchivedThatDay(): void
    {
        $this->login(self::VIEWER);

        $days = self::members($this->request('GET', $this->url('sgMain', '/days'))->toArray());

        // Disk's Thursday and Load's Friday are out of their access
        self::assertSame(['2026-11-02', '2026-11-03'], array_column($days, 'date'));
    }

    private function url(string $serviceGroup, string $suffix = ''): string
    {
        return "/api/reporting/availability/service_groups/{$this->ids[$serviceGroup]}{$suffix}" . self::week();
    }
}
