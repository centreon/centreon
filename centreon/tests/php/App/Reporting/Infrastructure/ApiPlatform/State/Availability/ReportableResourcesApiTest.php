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
 * The pickers of Reporting > Availability: GET /reporting/availability/hosts, host_groups and service_groups.
 */
final class ReportableResourcesApiTest extends ApiTestCase
{
    use AvailabilityApiTestTrait;

    public function testItRefusesAnAnonymousRequest(): void
    {
        $this->request('GET', '/api/reporting/availability/hosts');

        self::assertResponseStatusCodeSame(401);
    }

    public function testEachPickerNeedsItsPage(): void
    {
        $this->loginWithPages('rp-picker-no-page', AvailabilityPages::SERVICE_GROUPS);

        $this->request('GET', '/api/reporting/availability/hosts');
        self::assertResponseStatusCodeSame(403);
        $this->request('GET', '/api/reporting/availability/host_groups');
        self::assertResponseStatusCodeSame(403);
        $this->request('GET', '/api/reporting/availability/service_groups');
        self::assertResponseIsSuccessful();
    }

    public function testTheServicesPageListsTheHostsToo(): void
    {
        $accessGroupId = $this->loginWithPages('rp-picker-services', AvailabilityPages::SERVICES);
        $this->grantHost($accessGroupId, $this->ids['db01']);

        $names = array_column(self::members($this->request('GET', '/api/reporting/availability/hosts?name[lk]=rp-')->toArray()), 'name');

        self::assertSame(['rp-db-01'], $names);
    }

    public function testAnAdministratorPicksAnyEnabledResource(): void
    {
        $this->login('admin');

        $hosts = array_column(self::members($this->request('GET', '/api/reporting/availability/hosts?name[lk]=rp-')->toArray()), 'name');
        $hostGroups = array_column(self::members($this->request('GET', '/api/reporting/availability/host_groups?name[lk]=rp-hg')->toArray()), 'name');
        $serviceGroups = array_column(self::members($this->request('GET', '/api/reporting/availability/service_groups?name[lk]=rp-sg')->toArray()), 'name');

        self::assertSame(['rp-db-01', 'rp-web-01', 'rp-web-02'], $hosts);
        self::assertSame(['rp-hg-hidden', 'rp-hg-services', 'rp-hg-web'], $hostGroups);
        self::assertSame(['rp-sg-hidden', 'rp-sg-main'], $serviceGroups);
    }

    public function testARestrictedUserPicksTheResourcesTheyMaySeeOnly(): void
    {
        $this->login(self::VIEWER);

        $hosts = $this->request('GET', '/api/reporting/availability/hosts?name[lk]=rp-&itemsPerPage=1')->toArray();
        $hostGroups = self::members($this->request('GET', '/api/reporting/availability/host_groups')->toArray());
        $serviceGroups = self::members($this->request('GET', '/api/reporting/availability/service_groups')->toArray());

        self::assertSame(2, $hosts['totalItems']);
        self::assertSame(['rp-web-01'], array_column(self::members($hosts), 'name'));
        self::assertSame([['id' => $this->ids['hgWeb'], 'name' => 'rp-hg-web']], array_map(
            static fn (array $member): array => ['id' => $member['id'], 'name' => $member['name']],
            $hostGroups,
        ));
        self::assertSame(['rp-sg-main'], array_column($serviceGroups, 'name'));
    }

    public function testTheNameFilterMatchesItsWildcardsLiterally(): void
    {
        $this->login('admin');

        $names = array_column(self::members($this->request('GET', '/api/reporting/availability/hosts?name[lk]=rp_web')->toArray()), 'name');

        self::assertSame([], $names);
    }
}
