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
 * GET /reporting/availability/host_groups/{hostGroupId}, its hosts and its days.
 */
final class HostGroupAvailabilityApiTest extends ApiTestCase
{
    use AvailabilityApiTestTrait;

    public function testItRefusesAnAnonymousRequest(): void
    {
        $this->request('GET', $this->url('hgWeb'));

        self::assertResponseStatusCodeSame(401);
    }

    public function testItRefusesAUserWithoutTheHostGroupsPage(): void
    {
        $this->loginWithPages('rp-no-hg-page', [...AvailabilityPages::HOSTS, ...AvailabilityPages::SERVICE_GROUPS]);

        foreach (['', '/hosts', '/days', '/export'] as $suffix) {
            $this->request('GET', $this->url('hgWeb', $suffix), ['headers' => ['Accept' => '*/*']]);
            self::assertResponseStatusCodeSame(403, $suffix);
        }
        self::assertJsonContains(['message' => 'You are not allowed to report on host groups']);
    }

    public function testTheGroupIsItsAverageEnabledHostAsOnTheLegacyPage(): void
    {
        $this->login('admin');

        $body = $this->request('GET', $this->url('hgWeb'))->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame('rp-hg-web', $body['name']);
        // web-03 is disabled: neither counted nor averaged
        self::assertSame(3, $body['member_count']);
        self::assertSame(
            [
                ['up', 69_867, 11.55, 68.5, 1],
                ['down', 30_933, 5.11, 30.33, 7],
                ['unreachable', 1_200, 0.2, 1.18, 1],
                ['downtime', 12_000, 1.98, null, null],
                ['undetermined', 490_800, 81.15, null, null],
            ],
            self::statuses($body),
        );
        self::assertSame(9, $body['total_alerts']);
    }

    public function testARestrictedUserAveragesTheHostsTheyMaySeeOnly(): void
    {
        $this->login(self::VIEWER);

        $body = $this->request('GET', $this->url('hgWeb'))->toArray();

        self::assertResponseIsSuccessful();
        // db-01 is out of their access: its down time and its 5 alerts do not show
        self::assertSame(2, $body['member_count']);
        self::assertSame(
            [
                ['up', 104_800, 17.33, 95.45, 1],
                ['down', 3_200, 0.53, 2.91, 2],
                ['unreachable', 1_800, 0.3, 1.64, 1],
                ['downtime', 18_000, 2.98, null, null],
                ['undetermined', 477_000, 78.87, null, null],
            ],
            self::statuses($body),
        );
        self::assertSame(4, $body['total_alerts']);
    }

    public function testAGroupOutOfTheUsersAccessIsNotFoundAsAnUnknownOne(): void
    {
        $this->login(self::VIEWER);

        $forbidden = $this->request('GET', $this->url('hgHidden'));
        self::assertResponseStatusCodeSame(404);
        $unknown = $this->request('GET', '/api/reporting/availability/host_groups/999999' . self::week());
        self::assertResponseStatusCodeSame(404);

        self::assertSame($unknown->toArray(false), $forbidden->toArray(false));
        self::assertSame('Host group not found', $forbidden->toArray(false)['message']);
        foreach (['/hosts', '/days'] as $suffix) {
            $this->request('GET', $this->url('hgHidden', $suffix));
            self::assertResponseStatusCodeSame(404, $suffix);
        }
    }

    public function testADisabledGroupIsNotFound(): void
    {
        $hostGroupId = $this->insertHostGroup('rp-hg-disabled', [$this->ids['web01']], enabled: false);
        $this->login('admin');

        $this->request('GET', "/api/reporting/availability/host_groups/{$hostGroupId}" . self::week());

        self::assertResponseStatusCodeSame(404);
    }

    public function testAGroupWithoutAnyHostTheUserMaySeeIsUndetermined(): void
    {
        $accessGroupId = $this->loginWithPages('rp-group-only', AvailabilityPages::HOST_GROUPS);
        $this->grantGroups($accessGroupId, [$this->ids['hgWeb']]);

        $body = $this->request('GET', $this->url('hgWeb'))->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame(0, $body['member_count']);
        self::assertSame(['undetermined', 604_800, 100.0, null, null], self::statuses($body)[4]);
        self::assertSame(0, $body['total_alerts']);
        self::assertSame(0, $this->request('GET', $this->url('hgWeb', '/hosts'))->toArray()['totalItems']);
        self::assertSame([], self::members($this->request('GET', $this->url('hgWeb', '/days'))->toArray()));
    }

    public function testTheHostsAreListedSortedOnAStatus(): void
    {
        $this->login('admin');

        $members = self::members($this->request('GET', $this->url('hgWeb', '/hosts') . '&sort[undetermined]=desc')->toArray());

        self::assertResponseIsSuccessful();
        self::assertSame(['rp-web-02', 'rp-db-01', 'rp-web-01'], array_column($members, 'name'));
        self::assertSame(['down', 86_400, 14.29, 100.0, 5], self::statuses($members[1])[1]);
    }

    public function testARestrictedUserListsTheHostsTheyMaySeeOnly(): void
    {
        $this->login(self::VIEWER);

        $body = $this->request('GET', $this->url('hgWeb', '/hosts') . '&sort[total_alerts]=desc&itemsPerPage=1')->toArray();

        self::assertSame(2, $body['totalItems']);
        self::assertSame(['rp-web-01'], array_column(self::members($body), 'name'));
    }

    public function testTheHostsAreFilteredByName(): void
    {
        $this->login('admin');

        $members = self::members($this->request('GET', $this->url('hgWeb', '/hosts') . '&name[lk]=web')->toArray());

        self::assertSame(['rp-web-01', 'rp-web-02'], array_column($members, 'name'));
    }

    public function testEachDayIsTheAverageOfTheHostsArchivedThatDay(): void
    {
        $this->login('admin');

        $days = self::members($this->request('GET', $this->url('hgWeb', '/days'))->toArray());

        self::assertSame(['2026-11-02', '2026-11-03', '2026-11-04'], array_column($days, 'date'));
        // web-01 and db-01 that Monday; web-03 is disabled
        self::assertSame(
            [
                ['up', 40_000, 46.3, 46.3, 1],
                ['down', 46_400, 53.7, 53.7, 7],
                ['unreachable', 0, 0.0, 0.0, 0],
                ['downtime', 0, 0.0, null, null],
                ['undetermined', 0, 0.0, null, null],
            ],
            self::statuses($days[0]),
        );
    }

    public function testARestrictedUsersDaysLeaveOutTheHostsTheyMayNotSee(): void
    {
        $this->login(self::VIEWER);

        $days = self::members($this->request('GET', $this->url('hgWeb', '/days'))->toArray());

        self::assertSame(['up', 80_000, 92.59, 92.59, 1], self::statuses($days[0])[0]);
        self::assertSame(3, $days[0]['total_alerts']);
    }

    private function url(string $hostGroup, string $suffix = ''): string
    {
        return "/api/reporting/availability/host_groups/{$this->ids[$hostGroup]}{$suffix}" . self::week();
    }
}
