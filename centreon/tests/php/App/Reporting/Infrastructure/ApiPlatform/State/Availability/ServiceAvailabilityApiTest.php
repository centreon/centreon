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
 * GET /reporting/availability/hosts/{hostId}/services/{serviceId} and its days.
 */
final class ServiceAvailabilityApiTest extends ApiTestCase
{
    use AvailabilityApiTestTrait;
    private const PING = [
        ['ok', 166_400, 27.51, 96.3, 1],
        ['warning', 0, 0.0, 0.0, 0],
        ['critical', 6_400, 1.06, 3.7, 2],
        ['unknown', 0, 0.0, 0.0, 0],
        ['downtime', 0, 0.0, null, null],
        ['undetermined', 432_000, 71.43, null, null],
    ];

    public function testItRefusesAnAnonymousRequest(): void
    {
        $this->request('GET', $this->url('web01', 'ping'));

        self::assertResponseStatusCodeSame(401);
    }

    public function testItRefusesAUserWithoutTheServicesPage(): void
    {
        $this->loginWithPages('rp-hosts-only', AvailabilityPages::HOSTS);

        $this->request('GET', $this->url('web01', 'ping'));

        self::assertResponseStatusCodeSame(403);
        self::assertJsonContains(['message' => 'You are not allowed to report on services']);
    }

    public function testItReportsAsTheLegacyPageComputedIt(): void
    {
        $this->login('admin');

        $body = $this->request('GET', $this->url('web01', 'ping'))->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame($this->ids['ping'], $body['id']);
        self::assertSame('Ping', $body['name']);
        self::assertSame(['id' => $this->ids['web01'], 'name' => 'rp-web-01'], self::objectAt($body, 'host'));
        self::assertSame(self::PING, self::statuses($body));
        self::assertSame(3, $body['total_alerts']);
        self::assertArrayNotHasKey('host_id', $body);
    }

    public function testAServiceOfAHostGroupOfTheHostIsAServiceOfTheHost(): void
    {
        $this->login(self::VIEWER);

        $body = $this->request('GET', $this->url('web01', 'memory'))->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame(100.0, self::statuses($body)[5][2]);
    }

    public function testAServiceOutOfTheUsersAccessIsNotFoundAsAnUnknownOne(): void
    {
        $this->login(self::VIEWER);

        $forbidden = $this->request('GET', $this->url('web01', 'disk'));
        self::assertResponseStatusCodeSame(404);
        $unknown = $this->request('GET', "/api/reporting/availability/hosts/{$this->ids['web01']}/services/999999" . self::week());
        self::assertResponseStatusCodeSame(404);

        self::assertSame($unknown->toArray(false), $forbidden->toArray(false));
        self::assertSame('Service not found', $forbidden->toArray(false)['message']);
    }

    public function testAServiceOfAnotherHostIsNotFound(): void
    {
        $this->login('admin');

        $this->request('GET', $this->url('web01', 'load'));

        self::assertResponseStatusCodeSame(404);
    }

    public function testTheDaysAreTheArchivedDaysOfThePeriod(): void
    {
        $this->login('admin');

        $days = self::members($this->request('GET', $this->url('web01', 'ping', '/days'))->toArray());

        self::assertResponseIsSuccessful();
        self::assertSame(['2026-11-02', '2026-11-03'], array_column($days, 'date'));
        self::assertSame(
            [
                ['ok', 80_000, 92.59, 92.59, 1],
                ['warning', 0, 0.0, 0.0, 0],
                ['critical', 6_400, 7.41, 7.41, 2],
                ['unknown', 0, 0.0, 0.0, 0],
                ['downtime', 0, 0.0, null, null],
                ['undetermined', 0, 0.0, null, null],
            ],
            self::statuses($days[0]),
        );
        self::assertSame(3, $days[0]['total_alerts']);
    }

    public function testTheDaysOfAServiceOutOfTheUsersAccessAreNotFound(): void
    {
        $this->login(self::VIEWER);

        $this->request('GET', $this->url('web01', 'disk', '/days'));

        self::assertResponseStatusCodeSame(404);
    }

    private function url(string $host, string $service, string $suffix = ''): string
    {
        return "/api/reporting/availability/hosts/{$this->ids[$host]}/services/{$this->ids[$service]}{$suffix}" . self::week();
    }
}
