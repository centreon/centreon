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

namespace Tests\App\Monitoring\Infrastructure\ApiPlatform\State\Downtime;

use App\Monitoring\Application\Command\ScheduleDowntimesCommandHandler;
use App\Monitoring\Domain\Repository\MonitoredResourceRepository;
use App\Monitoring\Infrastructure\Dbal\DbalMonitoredResourceRepository;
use App\Monitoring\Infrastructure\Dbal\MonitoredHostTransformer;
use App\Monitoring\Infrastructure\Dbal\MonitoredServiceTransformer;
use App\Security\Domain\Service\AccessScopeResolver;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Tests\App\Monitoring\Infrastructure\ApiPlatform\DowntimesApiTestTrait;
use Tests\App\Monitoring\Infrastructure\Double\GroupsEmptiedAfterChecksResourceRepository;
use Tests\App\Monitoring\Infrastructure\Double\MembersUpToTheLimitResourceRepository;
use Tests\App\Monitoring\Infrastructure\InsertsRealTimeRows;
use Tests\App\Shared\ApiTestCase;

/**
 * The HTTP wiring of scheduling downtimes: route, access gates, validation of each field, the expansion of groups
 * and pollers, and the engine commands written. The rules themselves are pinned by the voter, validator, handler
 * and sender unit tests.
 */
final class ScheduleDowntimesProcessorTest extends ApiTestCase
{
    use DowntimesApiTestTrait;
    use InsertsRealTimeRows;
    private const URI = '/api/monitoring/downtimes';

    private Connection $connection;

    private int $pollerId;

    private int $hostId;

    private int $serviceId;

    private string $hostName;

    private int $start;

    private int $end;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;
        /** @var Connection $realTimeConnection */
        $realTimeConnection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $this->realTimeConnection = $realTimeConnection;

        $this->pollerId = $this->insertPoller();
        $this->hostName = 'web-' . bin2hex(random_bytes(4));
        $this->hostId = $this->insertHost($this->hostName, $this->pollerId);
        $this->serviceId = $this->insertService($this->hostId, 'ping', displayName: 'Ping');
        $this->start = time() + 3600;
        $this->end = $this->start + 7200;

        $this->useTestVarLibDirectory();
    }

    protected function tearDown(): void
    {
        $this->removeTestVarLibDirectory();

        parent::tearDown();
    }

    public function testItRequiresAuthentication(): void
    {
        $this->schedule(['resources' => [['host_id' => $this->hostId]]]);

        self::assertResponseStatusCodeSame(401);
    }

    public function testItAsksTheEnginesToScheduleAFixedDowntimeOnEveryResource(): void
    {
        $this->login();
        $notBefore = time();

        $response = $this->schedule([
            'resources' => [['host_id' => $this->hostId], ['host_id' => $this->hostId, 'service_id' => $this->serviceId]],
            'comment' => '  Disk replacement; back at 9am ',
            // ignored: a fixed downtime lasts its whole window
            'duration' => 60,
        ]);

        self::assertResponseStatusCodeSame(202);
        self::assertSame('', $response->getContent());
        self::assertSame(
            [
                "EXTERNALCMD:{$this->pollerId}:[<ts>] SCHEDULE_HOST_DOWNTIME;{$this->hostName};{$this->start};{$this->end};1;0;7200;admin;Disk replacement; back at 9am",
                "EXTERNALCMD:{$this->pollerId}:[<ts>] SCHEDULE_SVC_DOWNTIME;{$this->hostName};ping;{$this->start};{$this->end};1;0;7200;admin;Disk replacement; back at 9am",
            ],
            $this->sentCommands($notBefore),
        );
        self::assertCount(1, $this->centcoreEntries());
    }

    public function testAFlexibleDowntimeOnAHostAndItsServicesTakesItsDuration(): void
    {
        $this->insertService($this->hostId, 'disk');
        $this->insertService($this->hostId, 'old', enabled: false);
        $this->login();
        $notBefore = time();

        $this->schedule(['resources' => [['host_id' => $this->hostId]], 'fixed' => false, 'duration' => 1800, 'with_services' => true]);

        self::assertResponseStatusCodeSame(202);
        $timing = "{$this->start};{$this->end};0;0;1800;admin;Disk replacement";
        self::assertSame(
            [
                "EXTERNALCMD:{$this->pollerId}:[<ts>] SCHEDULE_HOST_DOWNTIME;{$this->hostName};{$timing}",
                "EXTERNALCMD:{$this->pollerId}:[<ts>] SCHEDULE_SVC_DOWNTIME;{$this->hostName};disk;{$timing}",
                "EXTERNALCMD:{$this->pollerId}:[<ts>] SCHEDULE_SVC_DOWNTIME;{$this->hostName};ping;{$timing}",
            ],
            $this->sentCommands($notBefore),
        );
    }

    public function testWithTheirServicesARestrictedUserReachesOnlyTheServicesItMaySee(): void
    {
        $this->insertService($this->hostId, 'secret');
        $user = $this->loginAsDowntimeUser($this->connection, self::ACL_ACCESS_READ_WRITE, [self::SCHEDULE_HOST_DOWNTIMES, self::SCHEDULE_SERVICE_DOWNTIMES]);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId, $this->serviceId);
        $notBefore = time();

        $this->schedule(['resources' => [['host_id' => $this->hostId]], 'with_services' => true]);

        self::assertResponseStatusCodeSame(202);
        $timing = "{$this->start};{$this->end};1;0;7200;{$user['alias']};Disk replacement";
        // the service the user may not see gets no downtime
        self::assertSame(
            [
                "EXTERNALCMD:{$this->pollerId}:[<ts>] SCHEDULE_HOST_DOWNTIME;{$this->hostName};{$timing}",
                "EXTERNALCMD:{$this->pollerId}:[<ts>] SCHEDULE_SVC_DOWNTIME;{$this->hostName};ping;{$timing}",
            ],
            $this->sentCommands($notBefore),
        );
    }

    public function testTheDatesAreReadWithTheirOffset(): void
    {
        $this->login();
        $notBefore = time();

        $this->schedule([
            'resources' => [['host_id' => $this->hostId]],
            'start_time' => (new \DateTimeImmutable('@' . $this->start))->setTimezone(new \DateTimeZone('+05:30'))->format(\DATE_ATOM),
            'end_time' => (new \DateTimeImmutable('@' . $this->end))->setTimezone(new \DateTimeZone('-03:00'))->format(\DATE_ATOM),
        ]);

        self::assertResponseStatusCodeSame(202);
        self::assertStringContainsString(";{$this->start};{$this->end};1;0;7200;", $this->sentCommands($notBefore)[0]);
    }

    public function testTheGroupsAndPollersAreExpandedAndEachResourceIsScheduledOnceThroughItsPoller(): void
    {
        $otherPollerId = $this->insertPoller();
        $dbName = 'db-' . bin2hex(random_bytes(4));
        $dbId = $this->insertHost($dbName, $otherPollerId);
        $diskId = $this->insertService($dbId, 'disk');
        $hostGroupId = $this->insertHostGroup('linux-' . bin2hex(random_bytes(4)), $this->hostId, $dbId);
        $serviceGroupId = $this->insertServiceGroup('storage-' . bin2hex(random_bytes(4)), [$dbId, $diskId], [$this->hostId, $this->serviceId]);
        $this->login();
        $notBefore = time();

        $this->schedule([
            'resources' => [['host_id' => $this->hostId, 'service_id' => $this->serviceId]],
            'host_group_ids' => [$hostGroupId],
            'service_group_ids' => [$serviceGroupId],
            'poller_ids' => [$otherPollerId],
        ]);

        self::assertResponseStatusCodeSame(202);
        $timing = "{$this->start};{$this->end};1;0;7200;admin;Disk replacement";
        self::assertEqualsCanonicalizing(
            [
                "EXTERNALCMD:{$this->pollerId}:[<ts>] SCHEDULE_SVC_DOWNTIME;{$this->hostName};ping;{$timing}",
                "EXTERNALCMD:{$this->pollerId}:[<ts>] SCHEDULE_HOST_DOWNTIME;{$this->hostName};{$timing}",
                "EXTERNALCMD:{$otherPollerId}:[<ts>] SCHEDULE_HOST_DOWNTIME;{$dbName};{$timing}",
                "EXTERNALCMD:{$otherPollerId}:[<ts>] SCHEDULE_SVC_DOWNTIME;{$dbName};disk;{$timing}",
            ],
            $this->sentCommands($notBefore),
        );
        self::assertCount(1, $this->centcoreEntries());
    }

    public function testARestrictedUserWithTheRightsSchedulesOnWhatItsAccessGroupsGrant(): void
    {
        $hiddenId = $this->insertHost('hidden-' . bin2hex(random_bytes(4)), $this->pollerId);
        $hostGroupId = $this->insertHostGroup('linux-' . bin2hex(random_bytes(4)), $this->hostId, $hiddenId);
        $user = $this->loginAsDowntimeUser($this->connection, self::ACL_ACCESS_READ_WRITE, [self::SCHEDULE_HOST_DOWNTIMES, self::SCHEDULE_SERVICE_DOWNTIMES]);
        $this->grantAclResource($this->connection, $user['accessGroupId'], hostGroupIds: [$hostGroupId]);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId, $this->serviceId);
        $notBefore = time();

        $this->schedule(['resources' => [['host_id' => $this->hostId, 'service_id' => $this->serviceId]], 'host_group_ids' => [$hostGroupId]]);

        self::assertResponseStatusCodeSame(202);
        // the host of the group the user may not see is left out
        self::assertSame(
            [
                "EXTERNALCMD:{$this->pollerId}:[<ts>] SCHEDULE_SVC_DOWNTIME;{$this->hostName};ping;{$this->start};{$this->end};1;0;7200;{$user['alias']};Disk replacement",
                "EXTERNALCMD:{$this->pollerId}:[<ts>] SCHEDULE_HOST_DOWNTIME;{$this->hostName};{$this->start};{$this->end};1;0;7200;{$user['alias']};Disk replacement",
            ],
            $this->sentCommands($notBefore),
        );
    }

    /**
     * @return iterable<string, array{int|null, list<string>, list<'host'|'service'|'with_services'|'host_group'|'service_group'|'poller'>, string}>
     */
    public static function provideMissingRights(): iterable
    {
        $both = [self::SCHEDULE_HOST_DOWNTIMES, self::SCHEDULE_SERVICE_DOWNTIMES];

        yield 'without the page' => [null, $both, ['host'], 'You are not allowed to schedule downtimes'];

        yield 'with the page read-only' => [self::ACL_ACCESS_READ_ONLY, $both, ['host'], 'You are not allowed to schedule downtimes'];

        yield 'a host without the host right' => [self::ACL_ACCESS_READ_WRITE, [self::SCHEDULE_SERVICE_DOWNTIMES], ['host'], 'You are not allowed to schedule a downtime on these targets'];

        yield 'a service without the service right' => [self::ACL_ACCESS_READ_WRITE, [self::SCHEDULE_HOST_DOWNTIMES], ['service'], 'You are not allowed to schedule a downtime on these targets'];

        yield 'a host with its services without the service right' => [self::ACL_ACCESS_READ_WRITE, [self::SCHEDULE_HOST_DOWNTIMES], ['host', 'with_services'], 'You are not allowed to schedule a downtime on these targets'];

        yield 'a host group without the host right' => [self::ACL_ACCESS_READ_WRITE, [self::SCHEDULE_SERVICE_DOWNTIMES], ['host_group'], 'You are not allowed to schedule a downtime on these targets'];

        yield 'a poller without the host right' => [self::ACL_ACCESS_READ_WRITE, [self::SCHEDULE_SERVICE_DOWNTIMES], ['poller'], 'You are not allowed to schedule a downtime on these targets'];

        yield 'a service group without the service right' => [self::ACL_ACCESS_READ_WRITE, [self::SCHEDULE_HOST_DOWNTIMES], ['service_group'], 'You are not allowed to schedule a downtime on these targets'];
    }

    /**
     * @param list<string> $actions
     * @param list<'host'|'service'|'with_services'|'host_group'|'service_group'|'poller'> $targets
     */
    #[DataProvider('provideMissingRights')]
    public function testItIsForbiddenWithoutTheRights(?int $accessRight, array $actions, array $targets, string $message): void
    {
        $hostGroupId = $this->insertHostGroup('linux-' . bin2hex(random_bytes(4)), $this->hostId);
        $serviceGroupId = $this->insertServiceGroup('network-' . bin2hex(random_bytes(4)), [$this->hostId, $this->serviceId]);
        $user = $this->loginAsDowntimeUser($this->connection, $accessRight, $actions);
        $this->grantAclResource($this->connection, $user['accessGroupId'], [$hostGroupId], [$serviceGroupId], [$this->pollerId]);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId, $this->serviceId);
        $input = ['resources' => []];
        foreach ($targets as $target) {
            match ($target) {
                'host' => $input['resources'][] = ['host_id' => $this->hostId],
                'service' => $input['resources'][] = ['host_id' => $this->hostId, 'service_id' => $this->serviceId],
                'with_services' => $input['with_services'] = true,
                'host_group' => $input['host_group_ids'] = [$hostGroupId],
                'service_group' => $input['service_group_ids'] = [$serviceGroupId],
                'poller' => $input['poller_ids'] = [$this->pollerId],
            };
        }

        $response = $this->schedule($input);

        self::assertResponseStatusCodeSame(403);
        self::assertSame($message, $response->toArray(false)['message']);
        self::assertSame([], $this->centcoreEntries());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideInvalidInputs(): iterable
    {
        yield 'no target' => [['resources' => []], '[resources] Choose at least one host, service, host group, service group or poller.'];

        yield 'a host id that is not positive' => [['resources' => [['host_id' => 0]]], '[resources[0].host_id] This value should be positive.'];

        yield 'an unknown service' => [['resources' => [['host_id' => 1, 'service_id' => 2_100_000_000]]], '[resources] One or more resources do not exist or are not accessible.'];

        yield 'an unknown host group' => [['host_group_ids' => [2_100_000_000]], '[host_group_ids] One or more host groups do not exist, are not accessible, or hold no accessible host.'];

        yield 'an unknown service group' => [['service_group_ids' => [2_100_000_000]], '[service_group_ids] One or more service groups do not exist, are not accessible, or hold no accessible service.'];

        yield 'an unknown poller' => [['poller_ids' => [2_100_000_000]], '[poller_ids] One or more pollers do not exist, are not accessible, or monitor no accessible host.'];

        yield 'a group id that is not positive' => [['host_group_ids' => [0]], '[host_group_ids[0]] This value should be positive.'];

        yield 'a service id that is not positive' => [['resources' => [['host_id' => 1, 'service_id' => 0]]], '[resources[0].service_id] This value should be positive.'];

        yield 'a negative host id' => [['resources' => [['host_id' => -1]]], '[resources[0].host_id] This value should be positive.'];

        yield 'a negative service id' => [['resources' => [['host_id' => 1, 'service_id' => -1]]], '[resources[0].service_id] This value should be positive.'];

        yield 'a negative service group id' => [['service_group_ids' => [-1]], '[service_group_ids[0]] This value should be positive.'];

        yield 'a negative poller id' => [['poller_ids' => [-1]], '[poller_ids[0]] This value should be positive.'];

        yield 'no start time' => [['start_time' => null], '[start_time] This value should not be null.'];

        yield 'a start time before 1970' => [['start_time' => '1969-12-31T23:59:59+00:00'], '[start_time] The start time cannot be before 1970.'];

        yield 'no end time' => [['end_time' => null], '[end_time] This value should not be null.'];

        yield 'an end time before the start time' => [['end_time' => '-1 hour'], '[end_time] The end time must be after the start time.'];

        yield 'an end time in the past' => [['start_time' => '2020-01-01T10:00:00+01:00', 'end_time' => '2020-01-01T12:00:00+01:00'], '[end_time] The end time must be in the future.'];

        yield 'an end time in 2100' => [['end_time' => '2100-01-01T00:00:00+00:00'], '[end_time] The end time must be before the year 2100.'];

        yield 'a flexible downtime without duration' => [['fixed' => false], '[duration] A flexible downtime needs a duration.'];

        yield 'a flexible downtime with a duration that is not positive' => [['fixed' => false, 'duration' => 0], '[duration] The duration must be a positive number of seconds.'];

        yield 'a flexible downtime longer than its window' => [['fixed' => false, 'duration' => 7201], '[duration] A flexible downtime cannot last longer than its window.'];

        yield 'an empty comment' => [['comment' => '   '], '[comment] This value should not be blank.'];

        yield 'a comment on two lines' => [['comment' => "first line\nsecond line"], '[comment] The comment must hold on one line, without control characters.'];

        // the length is counted in characters, as the domain counts it, not in bytes
        yield 'a comment longer than the maximum' => [['comment' => str_repeat('é', 4097)], '[comment] This value is too long. It should have 4096 characters or less.'];
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('provideInvalidInputs')]
    public function testAnInvalidInputIsRefused(array $input, string $message): void
    {
        $this->login();
        if (($input['end_time'] ?? null) === '-1 hour') {
            $input['end_time'] = (new \DateTimeImmutable('@' . ($this->start - 3600)))->format(\DATE_ATOM);
        }

        $this->schedule($input);

        self::assertResponseStatusCodeSame(422);
        self::assertJsonEquals(['code' => 422, 'message' => $message . "\n"]);
        self::assertSame([], $this->centcoreEntries());
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function provideTooManyTargets(): iterable
    {
        yield 'resources' => ['resources', 501, '[resources] This collection should contain 500 elements or less.'];

        yield 'host groups' => ['host_group_ids', 101, '[host_group_ids] This collection should contain 100 elements or less.'];

        yield 'service groups' => ['service_group_ids', 101, '[service_group_ids] This collection should contain 100 elements or less.'];

        yield 'pollers' => ['poller_ids', 101, '[poller_ids] This collection should contain 100 elements or less.'];
    }

    #[DataProvider('provideTooManyTargets')]
    public function testMoreTargetsThanTheMaximumAreRefused(string $field, int $count, string $message): void
    {
        $this->login();

        $this->schedule([$field => array_fill(0, $count, $field === 'resources' ? ['host_id' => $this->hostId] : $this->pollerId)]);

        self::assertResponseStatusCodeSame(422);
        self::assertJsonEquals(['code' => 422, 'message' => $message . "\n"]);
        self::assertSame([], $this->centcoreEntries());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideDatesWithoutOffset(): iterable
    {
        // read in the time zone of the server, it could be off by hours
        yield 'a start without offset' => ['start_time', '2030-12-13T14:00:00'];

        yield 'an end without offset' => ['end_time', '2030-12-13T16:00:00'];

        yield 'a relative start' => ['start_time', 'now'];

        yield 'a relative end' => ['end_time', '+1 hour'];

        yield 'a start with a space for a T' => ['start_time', '2030-12-13 14:00:00+01:00'];
    }

    #[DataProvider('provideDatesWithoutOffset')]
    public function testADateIsOnlyReadWithItsOffset(string $field, string $value): void
    {
        $this->login();

        $response = $this->schedule(['resources' => [['host_id' => $this->hostId]], $field => $value]);

        self::assertResponseStatusCodeSame(422);
        $message = $response->toArray(false)['message'];
        self::assertIsString($message);
        self::assertStringStartsWith("[{$field}]", $message);
        self::assertSame([], $this->centcoreEntries());
    }

    public function testAZuluDateIsReadAsUtc(): void
    {
        $this->login();
        $notBefore = time();

        $this->schedule([
            'resources' => [['host_id' => $this->hostId]],
            'start_time' => gmdate('Y-m-d\\TH:i:s\\Z', $this->start),
            'end_time' => gmdate('Y-m-d\\TH:i:s\\Z', $this->end),
        ]);

        self::assertResponseStatusCodeSame(202);
        self::assertStringContainsString(";{$this->start};{$this->end};1;0;7200;", $this->sentCommands($notBefore)[0]);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function provideMomentsAGroupIsEmptied(): iterable
    {
        yield 'once the request was validated' => [1];

        yield 'once the handler checked it, before its resources are loaded' => [2];
    }

    #[DataProvider('provideMomentsAGroupIsEmptied')]
    public function testAGroupEmptiedDuringTheRequestIsAFieldViolationAndNothingIsSent(int $checksBeforeEmptied): void
    {
        $hostGroupId = $this->insertHostGroup('linux-' . bin2hex(random_bytes(4)), $this->hostId);
        /** @var AccessScopeResolver $accessScopes */
        $accessScopes = self::getContainer()->get(AccessScopeResolver::class);
        self::getContainer()->set(MonitoredResourceRepository::class, new GroupsEmptiedAfterChecksResourceRepository(
            new DbalMonitoredResourceRepository($this->realTimeConnection, $accessScopes, new MonitoredHostTransformer(), new MonitoredServiceTransformer()),
            $checksBeforeEmptied,
        ));
        $this->login();

        $this->schedule(['resources' => [], 'host_group_ids' => [$hostGroupId]]);

        self::assertResponseStatusCodeSame(422);
        self::assertJsonEquals(['code' => 422, 'message' => "[host_group_ids] One or more host groups do not exist, are not accessible, or hold no accessible host.\n"]);
        self::assertSame([], $this->centcoreEntries());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideTargetsExpandingBeyondTheMaximum(): iterable
    {
        yield 'a poller' => [['resources' => [], 'poller_ids' => ['poller']]];

        yield 'a host with its services' => [['with_services' => true]];
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('provideTargetsExpandingBeyondTheMaximum')]
    public function testTargetsExpandingBeyondTheMaximumAreRefusedAndNothingIsSent(array $input): void
    {
        /** @var AccessScopeResolver $accessScopes */
        $accessScopes = self::getContainer()->get(AccessScopeResolver::class);
        self::getContainer()->set(MonitoredResourceRepository::class, new MembersUpToTheLimitResourceRepository(
            new DbalMonitoredResourceRepository($this->realTimeConnection, $accessScopes, new MonitoredHostTransformer(), new MonitoredServiceTransformer()),
            $this->pollerId,
        ));
        $this->login();
        if (isset($input['poller_ids'])) {
            $input['poller_ids'] = [$this->pollerId];
        }

        $response = $this->schedule($input);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(
            sprintf(
                'The targets expand to more than the %d hosts and services a request may schedule a downtime on. Nothing was sent.',
                ScheduleDowntimesCommandHandler::MAX_TARGETS,
            ),
            $this->errorMessage($response),
        );
        self::assertSame([], $this->centcoreEntries());
    }

    public function testThroughAPollerARestrictedUserReachesOnlyTheHostsItMaySee(): void
    {
        $this->insertHost('hidden-' . bin2hex(random_bytes(4)), $this->pollerId);
        $user = $this->loginAsDowntimeUser($this->connection, self::ACL_ACCESS_READ_WRITE, [self::SCHEDULE_HOST_DOWNTIMES, self::SCHEDULE_SERVICE_DOWNTIMES]);
        $this->grantAclResource($this->connection, $user['accessGroupId'], pollerIds: [$this->pollerId]);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId);
        $notBefore = time();

        $this->schedule(['resources' => [], 'poller_ids' => [$this->pollerId]]);

        self::assertResponseStatusCodeSame(202);
        // the other host of the poller, out of the user's sight, gets no downtime
        self::assertSame(
            ["EXTERNALCMD:{$this->pollerId}:[<ts>] SCHEDULE_HOST_DOWNTIME;{$this->hostName};{$this->start};{$this->end};1;0;7200;{$user['alias']};Disk replacement"],
            $this->sentCommands($notBefore),
        );
    }

    public function testThroughAServiceGroupARestrictedUserReachesOnlyTheServicesItMaySee(): void
    {
        $secretId = $this->insertService($this->hostId, 'secret');
        $serviceGroupId = $this->insertServiceGroup('network-' . bin2hex(random_bytes(4)), [$this->hostId, $this->serviceId], [$this->hostId, $secretId]);
        $user = $this->loginAsDowntimeUser($this->connection, self::ACL_ACCESS_READ_WRITE, [self::SCHEDULE_HOST_DOWNTIMES, self::SCHEDULE_SERVICE_DOWNTIMES]);
        $this->grantAclResource($this->connection, $user['accessGroupId'], serviceGroupIds: [$serviceGroupId]);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId, $this->serviceId);
        $notBefore = time();

        $this->schedule(['resources' => [], 'service_group_ids' => [$serviceGroupId]]);

        self::assertResponseStatusCodeSame(202);
        // the other service of the group, out of the user's sight, gets no downtime
        self::assertSame(
            ["EXTERNALCMD:{$this->pollerId}:[<ts>] SCHEDULE_SVC_DOWNTIME;{$this->hostName};ping;{$this->start};{$this->end};1;0;7200;{$user['alias']};Disk replacement"],
            $this->sentCommands($notBefore),
        );
    }

    public function testAPollerOutsideTheAclResourceOfARestrictedUserIsRefusedAndNothingIsSent(): void
    {
        $user = $this->loginAsDowntimeUser($this->connection, self::ACL_ACCESS_READ_WRITE, [self::SCHEDULE_HOST_DOWNTIMES, self::SCHEDULE_SERVICE_DOWNTIMES]);
        // the resource lists another poller: listing none would grant them all
        $this->grantAclResource($this->connection, $user['accessGroupId'], pollerIds: [$this->insertPoller()]);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId);

        $this->schedule(['resources' => [], 'poller_ids' => [$this->pollerId]]);

        self::assertResponseStatusCodeSame(422);
        self::assertJsonEquals(['code' => 422, 'message' => "[poller_ids] One or more pollers do not exist, are not accessible, or monitor no accessible host.\n"]);
        self::assertSame([], $this->centcoreEntries());
    }

    public function testAServiceGroupOutsideTheAclResourceOfARestrictedUserIsRefusedAndNothingIsSent(): void
    {
        $serviceGroupId = $this->insertServiceGroup('network-' . bin2hex(random_bytes(4)), [$this->hostId, $this->serviceId]);
        $otherGroupId = $this->insertServiceGroup('storage-' . bin2hex(random_bytes(4)), [$this->hostId, $this->serviceId]);
        $user = $this->loginAsDowntimeUser($this->connection, self::ACL_ACCESS_READ_WRITE, [self::SCHEDULE_HOST_DOWNTIMES, self::SCHEDULE_SERVICE_DOWNTIMES]);
        $this->grantAclResource($this->connection, $user['accessGroupId'], serviceGroupIds: [$otherGroupId]);
        // the service itself is granted: only the group is out of reach
        $this->grantInAclCache($user['accessGroupId'], $this->hostId, $this->serviceId);

        $this->schedule(['resources' => [], 'service_group_ids' => [$serviceGroupId]]);

        self::assertResponseStatusCodeSame(422);
        self::assertJsonEquals(['code' => 422, 'message' => "[service_group_ids] One or more service groups do not exist, are not accessible, or hold no accessible service.\n"]);
        self::assertSame([], $this->centcoreEntries());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideWindowsAtTheLimits(): iterable
    {
        yield 'a flexible downtime lasting its whole window' => [['fixed' => false, 'duration' => 7200], '{start};{end};0;0;7200;'];

        yield 'an end at the last second before 2100' => [['end_time' => '2099-12-31T23:59:59Z'], '{start};4102444799;1;0;'];

        yield 'a start at the first second of 1970' => [['start_time' => '1970-01-01T00:00:00Z'], ';0;{end};1;0;{end};'];
    }

    /**
     * The request validation and the domain agree at their limits: what one accepts, the other does too.
     *
     * @param array<string, mixed> $input
     */
    #[DataProvider('provideWindowsAtTheLimits')]
    public function testAWindowAtTheLimitsIsScheduled(array $input, string $timing): void
    {
        $this->login();
        $notBefore = time();

        $this->schedule($input);

        self::assertResponseStatusCodeSame(202);
        $expected = "SCHEDULE_HOST_DOWNTIME;{$this->hostName}" . str_replace(['{start}', '{end}'], [";{$this->start}", (string) $this->end], $timing);
        self::assertStringContainsString($expected, $this->sentCommands($notBefore)[0]);
    }

    public function testAMetaServiceReachedThroughAServiceGroupIsScheduledOnItsPoller(): void
    {
        $metaPollerId = $this->insertPoller();
        // the engines know a meta service as a service of the "_Module_Meta" host, named after its id
        $metaHostId = $this->insertHost('_Module_Meta', $metaPollerId);
        $metaId = $this->insertService($metaHostId, 'meta_7', displayName: 'Total traffic');
        $serviceGroupId = $this->insertServiceGroup('network-' . bin2hex(random_bytes(4)), [$metaHostId, $metaId]);
        $this->login();
        $notBefore = time();

        $this->schedule(['resources' => [], 'service_group_ids' => [$serviceGroupId]]);

        self::assertResponseStatusCodeSame(202);
        self::assertSame(
            ["EXTERNALCMD:{$metaPollerId}:[<ts>] SCHEDULE_SVC_DOWNTIME;_Module_Meta;meta_7;{$this->start};{$this->end};1;0;7200;admin;Disk replacement"],
            $this->sentCommands($notBefore),
        );
    }

    /**
     * @return iterable<string, array{'host_group_ids'|'service_group_ids'|'poller_ids'|'resources'}>
     */
    public static function provideIdsAsStrings(): iterable
    {
        yield 'a host group id' => ['host_group_ids'];

        yield 'a service group id' => ['service_group_ids'];

        yield 'a poller id' => ['poller_ids'];

        yield 'a host id' => ['resources'];
    }

    /**
     * An id is a JSON number: the same id as a string is refused, though it names an existing target.
     *
     * @param 'host_group_ids'|'service_group_ids'|'poller_ids'|'resources' $field
     */
    #[DataProvider('provideIdsAsStrings')]
    public function testAnIdGivenAsAStringIsRefusedAndNothingIsSent(string $field): void
    {
        $this->login();
        $id = (string) match ($field) {
            'host_group_ids' => $this->insertHostGroup('linux-' . bin2hex(random_bytes(4)), $this->hostId),
            'service_group_ids' => $this->insertServiceGroup('network-' . bin2hex(random_bytes(4)), [$this->hostId, $this->serviceId]),
            'poller_ids' => $this->pollerId,
            'resources' => $this->hostId,
        };

        $this->schedule($field === 'resources' ? ['resources' => [['host_id' => $id]]] : ['resources' => [], $field => [$id]]);

        self::assertResponseStatusCodeSame(422);
        $path = $field === 'resources' ? 'resources[0].host_id' : "{$field}[0]";
        self::assertJsonEquals(['code' => 422, 'message' => "[{$path}] This value should be of type int.\n"]);
        self::assertSame([], $this->centcoreEntries());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideBooleansAsStrings(): iterable
    {
        yield 'fixed' => ['fixed', 'true'];

        yield 'with_services' => ['with_services', 'false'];
    }

    /**
     * A boolean is a JSON boolean: the same value as a string is refused, not read as what it spells.
     */
    #[DataProvider('provideBooleansAsStrings')]
    public function testABooleanGivenAsAStringIsRefusedAndNothingIsSent(string $field, string $value): void
    {
        $this->login();

        $this->schedule([$field => $value]);

        self::assertResponseStatusCodeSame(422);
        self::assertJsonEquals(['code' => 422, 'message' => "[{$field}] This value should be of type bool.\n"]);
        self::assertSame([], $this->centcoreEntries());
    }

    public function testAnInvalidInputIsRefusedBeforeTheRightsOnItsTargetsAreChecked(): void
    {
        // the user may not schedule a downtime on a host: a valid request would answer 403
        $user = $this->loginAsDowntimeUser($this->connection, self::ACL_ACCESS_READ_WRITE, [self::SCHEDULE_SERVICE_DOWNTIMES]);
        $this->grantInAclCache($user['accessGroupId'], $this->hostId);

        $this->schedule(['resources' => [['host_id' => $this->hostId]], 'comment' => '   ']);

        self::assertResponseStatusCodeSame(422);
        self::assertJsonEquals(['code' => 422, 'message' => "[comment] This value should not be blank.\n"]);
        self::assertSame([], $this->centcoreEntries());
    }

    public function testAnInvalidDateIsRefused(): void
    {
        $this->login();

        $this->schedule(['resources' => [['host_id' => $this->hostId]], 'start_time' => 'not a date']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->centcoreEntries());
    }

    public function testATargetOutsideTheScopeOfARestrictedUserIsRefusedLikeAnUnknownOne(): void
    {
        $hostGroupId = $this->insertHostGroup('linux-' . bin2hex(random_bytes(4)), $this->hostId);
        $user = $this->loginAsDowntimeUser($this->connection, self::ACL_ACCESS_READ_WRITE, [self::SCHEDULE_HOST_DOWNTIMES, self::SCHEDULE_SERVICE_DOWNTIMES]);
        // the host is granted, not its service, and no host group is
        $this->grantInAclCache($user['accessGroupId'], $this->hostId);

        $this->schedule(['resources' => [['host_id' => $this->hostId], ['host_id' => $this->hostId, 'service_id' => $this->serviceId]]]);
        self::assertResponseStatusCodeSame(422);
        self::assertJsonEquals(['code' => 422, 'message' => "[resources] One or more resources do not exist or are not accessible.\n"]);

        $this->schedule(['host_group_ids' => [$hostGroupId]]);
        self::assertResponseStatusCodeSame(422);
        self::assertJsonEquals(['code' => 422, 'message' => "[host_group_ids] One or more host groups do not exist, are not accessible, or hold no accessible host.\n"]);

        self::assertSame([], $this->centcoreEntries());
    }

    public function testAResourceWhoseNameCannotBeWrittenInACommandIsRefused(): void
    {
        $hostName = 'db;' . bin2hex(random_bytes(4));
        $hostId = $this->insertHost($hostName, $this->pollerId);
        $this->login();

        $response = $this->schedule(['resources' => [['host_id' => $this->hostId], ['host_id' => $hostId]]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(
            "The engines cannot address \"{$hostName}\": its name holds a semicolon or a control character. Nothing was sent.",
            $this->errorMessage($response),
        );
        self::assertSame([], $this->centcoreEntries());
    }

    public function testItAnswersUnavailableWhenTheCommandsCannotBeHandedToTheEngines(): void
    {
        $this->removeCentcoreDirectory();
        $this->login();

        $this->schedule(['resources' => [['host_id' => $this->hostId]]]);

        self::assertResponseStatusCodeSame(503);
    }

    /**
     * Sends the input over a valid fixed downtime on the host, from an hour ahead for two hours. A null value leaves
     * the field out.
     *
     * @param array<string, mixed> $input
     */
    private function schedule(array $input): ResponseInterface
    {
        $json = array_filter(
            [
                'resources' => [['host_id' => $this->hostId]],
                'start_time' => (new \DateTimeImmutable('@' . $this->start))->format(\DATE_ATOM),
                'end_time' => (new \DateTimeImmutable('@' . $this->end))->format(\DATE_ATOM),
                'fixed' => true,
                'comment' => 'Disk replacement',
                ...$input,
            ],
            static fn (mixed $value): bool => $value !== null,
        );

        return $this->request('POST', self::URI, ['json' => $json]);
    }

    /**
     * The message of an error answer. Its code is left out: for a domain exception, the shared error listener gives
     * the exception's own code, which is not part of this API.
     */
    private function errorMessage(ResponseInterface $response): mixed
    {
        return $response->toArray(false)['message'] ?? null;
    }
}
