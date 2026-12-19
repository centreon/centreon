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

namespace Tests\App\Reporting\Infrastructure\ApiPlatform;

use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Tests\App\Reporting\Infrastructure\AvailabilityFixtures;
use Tests\App\Reporting\Infrastructure\AvailabilityPages;
use Webmozart\Assert\Assert;

/**
 * A platform to report on, the week of Monday 2026-11-02, every day reported all day: 604800 seconds.
 *
 * - hosts: web-01 (archived 3 days of 7), web-02 (never archived), web-03 (disabled), db-01 (archived 1 day);
 * - services: Ping and Disk on web-01, Memory on web-01 through the host group "hg-services", Load on db-01;
 * - host groups: "hg-web" (the four hosts), "hg-hidden" (web-01);
 * - service groups: "sg-main" (web-01/Ping, web-01/Disk, db-01/Load), "sg-hidden" (web-01/Ping).
 *
 * The viewer, a restricted user, is granted the four pages; web-01, web-02, web-01/Ping and web-01/Memory in the
 * ACL cache; "hg-web" and "sg-main" by an ACL resource. Days outside the week are archived too, to be left out.
 *
 * Requires the using class to extend Tests\App\Shared\ApiTestCase.
 */
trait AvailabilityApiTestTrait
{
    use AvailabilityFixtures;
    use ClockSensitiveTrait;
    private const VIEWER = 'rp-viewer';

    /** @var array<string, int> */
    private array $ids = [];

    private int $viewerAccessGroupId;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;
        self::mockTime('2026-12-16 10:30:00');
        $this->buildPlatform();
    }

    private function buildPlatform(): void
    {
        $this->setReportingSettings(['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']);

        $web01 = $this->insertHost('rp-web-01');
        $web02 = $this->insertHost('rp-web-02');
        $web03 = $this->insertHost('rp-web-03', enabled: false);
        $db01 = $this->insertHost('rp-db-01');
        $ping = $this->insertService('Ping', $web01);
        $disk = $this->insertService('Disk', $web01);
        $load = $this->insertService('Load', $db01);
        $hgServices = $this->insertHostGroup('rp-hg-services', [$web01]);
        $memory = $this->insertHostGroupService('Memory', $hgServices);
        $hgWeb = $this->insertHostGroup('rp-hg-web', [$web01, $web02, $web03, $db01]);
        $hgHidden = $this->insertHostGroup('rp-hg-hidden', [$web01]);
        $sgMain = $this->insertServiceGroup('rp-sg-main', [[$web01, $ping], [$web01, $disk], [$db01, $load]]);
        $sgHidden = $this->insertServiceGroup('rp-sg-hidden', [[$web01, $ping]]);

        $monday = self::day('2026-11-02');
        $this->archiveHostDay($web01, $monday, ['up' => 80_000, 'down' => 6_400], ['up' => 1, 'down' => 2]);
        $this->archiveHostDay($web01, $monday + self::DAY, ['up' => 86_400]);
        $this->archiveHostDay($web01, $monday + 2 * self::DAY, ['up' => 43_200, 'unreachable' => 3_600, 'downtime' => 36_000, 'undetermined' => 3_600], ['unreachable' => 1]);
        $this->archiveHostDay($db01, $monday, ['down' => 86_400], ['down' => 5]);
        $this->archiveHostDay($web03, $monday, ['down' => 86_400], ['down' => 50]);
        $this->archiveServiceDay($web01, $ping, $monday, ['ok' => 80_000, 'critical' => 6_400], ['ok' => 1, 'critical' => 2]);
        $this->archiveServiceDay($web01, $ping, $monday + self::DAY, ['ok' => 86_400]);
        $this->archiveServiceDay($web01, $disk, $monday + 3 * self::DAY, ['warning' => 86_400], ['warning' => 3]);
        $this->archiveServiceDay($db01, $load, $monday + 4 * self::DAY, ['unknown' => 86_400], ['unknown' => 4]);
        // outside the week
        foreach ([$monday - self::DAY, $monday + 7 * self::DAY] as $outside) {
            $this->archiveHostDay($web01, $outside, ['down' => 86_400], ['down' => 99]);
            $this->archiveServiceDay($web01, $ping, $outside, ['critical' => 86_400], ['critical' => 99]);
        }

        $viewerId = $this->insertContact(self::VIEWER);
        $this->viewerAccessGroupId = $this->insertAccessGroup($viewerId, 'rp-viewers');
        $this->grantPages($this->viewerAccessGroupId, [...AvailabilityPages::HOSTS, ...AvailabilityPages::SERVICES, ...AvailabilityPages::HOST_GROUPS, ...AvailabilityPages::SERVICE_GROUPS]);
        $this->grantHost($this->viewerAccessGroupId, $web01);
        $this->grantHost($this->viewerAccessGroupId, $web02);
        $this->grantService($this->viewerAccessGroupId, $web01, $ping);
        $this->grantService($this->viewerAccessGroupId, $web01, $memory);
        $this->grantGroups($this->viewerAccessGroupId, [$hgWeb], [$sgMain]);

        $this->ids = [
            'web01' => $web01, 'web02' => $web02, 'web03' => $web03, 'db01' => $db01,
            'ping' => $ping, 'disk' => $disk, 'load' => $load, 'memory' => $memory,
            'hgWeb' => $hgWeb, 'hgHidden' => $hgHidden, 'sgMain' => $sgMain, 'sgHidden' => $sgHidden,
        ];
    }

    /**
     * The query asking for the week of the platform.
     */
    private static function week(): string
    {
        return '?start=2026-11-02&end=2026-11-08';
    }

    /**
     * The value at a path of a decoded response.
     */
    private static function at(mixed $value, string|int ...$path): mixed
    {
        foreach ($path as $key) {
            Assert::isArray($value);
            Assert::keyExists($value, $key);
            $value = $value[$key];
        }

        return $value;
    }

    /**
     * The object at a path of a decoded response, without its JSON-LD type.
     *
     * @return array<array-key, mixed>
     */
    private static function objectAt(mixed $value, string|int ...$path): array
    {
        $object = self::at($value, ...$path);
        Assert::isArray($object);
        unset($object['@type']);

        return $object;
    }

    /**
     * A restricted user granted the pages only, nothing to report on.
     *
     * @param list<int> $pages
     */
    private function loginWithPages(string $alias, array $pages, int $accessRight = AvailabilityPages::READ_ONLY): int
    {
        $contactId = $this->insertContact($alias);
        $accessGroupId = $this->insertAccessGroup($contactId, $alias . '-group');
        if ($pages !== []) {
            $this->grantPages($accessGroupId, $pages, $accessRight);
        }
        $this->login($alias);

        return $accessGroupId;
    }

    /**
     * The statuses of a report, a member or a day: status, duration, percentage, percentage of known time, alerts.
     *
     * @return list<array{mixed, mixed, float, ?float, mixed}>
     */
    private static function statuses(mixed $body): array
    {
        Assert::isArray($body);
        Assert::isArray($body['statuses'] ?? null);

        $statuses = [];
        foreach ($body['statuses'] as $status) {
            Assert::isArray($status);
            Assert::numeric($status['percentage']);
            Assert::nullOrNumeric($status['percentage_of_known_time']);
            $statuses[] = [
                $status['status'],
                $status['duration'],
                (float) $status['percentage'],
                $status['percentage_of_known_time'] === null ? null : (float) $status['percentage_of_known_time'],
                $status['alerts'],
            ];
        }

        return $statuses;
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private static function members(mixed $collection): array
    {
        Assert::isArray($collection);
        Assert::isArray($collection['member'] ?? null);
        Assert::allIsArray($collection['member']);

        return array_values($collection['member']);
    }
}
