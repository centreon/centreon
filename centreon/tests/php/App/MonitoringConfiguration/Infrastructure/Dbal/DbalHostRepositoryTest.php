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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Dbal;

use App\MonitoringConfiguration\Domain\Aggregate\CheckOptions;
use App\MonitoringConfiguration\Domain\Aggregate\Command\CommandId;
use App\MonitoringConfiguration\Domain\Aggregate\ContactGroup\ContactGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\DataProcessing;
use App\MonitoringConfiguration\Domain\Aggregate\ExtendedInformations;
use App\MonitoringConfiguration\Domain\Aggregate\GeoCoordinates;
use App\MonitoringConfiguration\Domain\Aggregate\Host\Host;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostAddress;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostName;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostState;
use App\MonitoringConfiguration\Domain\Aggregate\HostAlias;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryId;
use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\HostMacro;
use App\MonitoringConfiguration\Domain\Aggregate\HostMacroId;
use App\MonitoringConfiguration\Domain\Aggregate\HostMacroName;
use App\MonitoringConfiguration\Domain\Aggregate\HostSeverity\HostSeverityId;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaId;
use App\MonitoringConfiguration\Domain\Aggregate\NotificationContact\NotificationContactId;
use App\MonitoringConfiguration\Domain\Aggregate\NotificationOptionEnum;
use App\MonitoringConfiguration\Domain\Aggregate\Notifications;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Aggregate\SchedulingOptions;
use App\MonitoringConfiguration\Domain\Aggregate\SnmpCommunity;
use App\MonitoringConfiguration\Domain\Aggregate\SnmpVersionEnum;
use App\MonitoringConfiguration\Domain\Aggregate\TimePeriod\TimePeriodId;
use App\MonitoringConfiguration\Domain\Aggregate\Timezone\TimezoneId;
use App\MonitoringConfiguration\Domain\Repository\Criteria\HostCriteria;
use App\MonitoringConfiguration\Infrastructure\Dbal\DbalHostRepository;
use App\MonitoringConfiguration\Infrastructure\Dbal\HostTransformer;
use App\MonitoringConfiguration\Infrastructure\Dbal\NotificationsTransformer;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Security\Infrastructure\Dbal\DbalResourceAccessRepository;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\Aggregate\TriStateEnum;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Infrastructure\InMemory\InMemoryPaginator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\App\Security\Infrastructure\Double\FakeAccessGroupRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class DbalHostRepositoryTest extends KernelTestCase
{
    private Connection $connection;

    private Connection $realTimeConnection;

    private FakeAccessGroupRepository $accessGroupRepository;

    private DbalHostRepository $repository;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        /** @var Connection $realTimeConnection */
        $realTimeConnection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $this->realTimeConnection = $realTimeConnection;

        $this->accessGroupRepository = new FakeAccessGroupRepository();

        $this->repository = new DbalHostRepository(
            $this->connection,
            new HostTransformer(),
            new NotificationsTransformer(),
            new AccessScopeResolver(new DbalResourceAccessRepository($this->connection, $this->realTimeConnection, $this->accessGroupRepository)),
        );
    }

    public function testItMapsAHostWithItsPollerAndTemplates(): void
    {
        $pollerId = $this->createPoller('Central');
        $templateOneId = $this->createHostTemplate('generic-active-host');
        $templateTwoId = $this->createHostTemplate('generic-passive-host');
        $hostId = $this->createHost('server-01', $pollerId, alias: 'srv01', address: '10.0.0.1');
        $this->linkHostToTemplate($hostId, $templateOneId);
        $this->linkHostToTemplate($hostId, $templateTwoId);

        $hosts = iterator_to_array($this->repository->findAll(HostCriteria::unscoped()));

        self::assertCount(1, $hosts);
        $host = $hosts[0];
        self::assertSame($hostId, $host->id()->value);
        self::assertSame('server-01', $host->name->value);
        self::assertSame('srv01', $host->alias?->value);
        self::assertSame('10.0.0.1', $host->address->value);
        self::assertTrue($host->activated);
        self::assertSame($pollerId, $host->pollerId->value);
        self::assertEqualsCanonicalizing(
            [$templateOneId, $templateTwoId],
            array_map(static fn (HostTemplateId $id): int => $id->value, iterator_to_array($host->templateIds)),
        );
    }

    public function testItDoesNotDuplicateAHostWithMultipleTemplates(): void
    {
        $pollerId = $this->createPoller('Central');
        $templateOneId = $this->createHostTemplate('template-a');
        $templateTwoId = $this->createHostTemplate('template-b');
        $hostId = $this->createHost('server-02', $pollerId);
        $this->linkHostToTemplate($hostId, $templateOneId);
        $this->linkHostToTemplate($hostId, $templateTwoId);

        self::assertCount(1, iterator_to_array($this->repository->findAll(HostCriteria::unscoped())));
    }

    public function testItTreatsAnEmptyAliasAsNull(): void
    {
        $pollerId = $this->createPoller('Central');
        $this->createHost('server-03', $pollerId, alias: '');

        $host = iterator_to_array($this->repository->findAll(HostCriteria::unscoped()))[0];

        self::assertNull($host->alias);
    }

    public function testItExcludesHostTemplatesFromTheListing(): void
    {
        $pollerId = $this->createPoller('Central');
        $this->createHostTemplate('a-template');
        $this->createHost('a-real-host', $pollerId);

        $hosts = iterator_to_array($this->repository->findAll(HostCriteria::unscoped()));

        self::assertCount(1, $hosts);
        self::assertSame('a-real-host', $hosts[0]->name->value);
    }

    public function testItCountsEveryHostButNotTheTemplates(): void
    {
        $before = $this->repository->countAll();
        $pollerId = $this->createPoller('Central');
        $this->createHostTemplate('a-template');
        $this->createHost('an-enabled-host', $pollerId);
        $this->createHost('a-disabled-host', $pollerId, activated: false);

        self::assertSame($before + 2, $this->repository->countAll());
    }

    public function testItFiltersByNameUsingLike(): void
    {
        $pollerId = $this->createPoller('Central');
        $matchingId = $this->createHost('web-frontend', $pollerId);
        $this->createHost('database-backend', $pollerId);

        $hosts = iterator_to_array($this->repository->findAll(HostCriteria::unscoped()->withName('front')));

        self::assertCount(1, $hosts);
        self::assertSame($matchingId, $hosts[0]->id()->value);
    }

    public function testItFiltersByTemplateId(): void
    {
        $pollerId = $this->createPoller('Central');
        $templateId = $this->createHostTemplate('linux-template');
        $matchingId = $this->createHost('host-with-template', $pollerId);
        $this->linkHostToTemplate($matchingId, $templateId);
        $this->createHost('host-without-template', $pollerId);

        $hosts = iterator_to_array($this->repository->findAll(HostCriteria::unscoped()->withTemplateId($templateId)));

        self::assertCount(1, $hosts);
        self::assertSame($matchingId, $hosts[0]->id()->value);
    }

    public function testItFiltersByGroupId(): void
    {
        $pollerId = $this->createPoller('Central');
        $groupId = $this->createHostGroup('Linux-Servers');
        $matchingId = $this->createHost('grouped-host', $pollerId);
        $this->linkHostToGroup($matchingId, $groupId);
        $this->createHost('ungrouped-host', $pollerId);

        $hosts = iterator_to_array($this->repository->findAll(HostCriteria::unscoped()->withGroupId($groupId)));

        self::assertCount(1, $hosts);
        self::assertSame($matchingId, $hosts[0]->id()->value);
    }

    public function testItFiltersByPollerId(): void
    {
        $pollerOneId = $this->createPoller('Central');
        $pollerTwoId = $this->createPoller('Remote-Poller');
        $matchingId = $this->createHost('on-poller-one', $pollerOneId);
        $this->createHost('on-poller-two', $pollerTwoId);

        $hosts = iterator_to_array($this->repository->findAll(HostCriteria::unscoped()->withPollerId($pollerOneId)));

        self::assertCount(1, $hosts);
        self::assertSame($matchingId, $hosts[0]->id()->value);
    }

    public function testItFiltersByActivatedStatus(): void
    {
        $pollerId = $this->createPoller('Central');
        $this->createHost('active-host', $pollerId, activated: true);
        $inactiveId = $this->createHost('inactive-host', $pollerId, activated: false);

        $hosts = iterator_to_array($this->repository->findAll(HostCriteria::unscoped()->withActivated(false)));

        self::assertCount(1, $hosts);
        self::assertSame($inactiveId, $hosts[0]->id()->value);
    }

    public function testItPaginatesResults(): void
    {
        $pollerId = $this->createPoller('Central');
        for ($hostNumber = 1; $hostNumber <= 3; $hostNumber++) {
            $this->createHost('host-' . $hostNumber, $pollerId);
        }

        $result = $this->repository->findAll(HostCriteria::unscoped()->withPagination(new Pagination(1, 2)));

        self::assertInstanceOf(InMemoryPaginator::class, $result);
        self::assertSame(3, $result->getTotalItems());
        self::assertCount(2, iterator_to_array($result));
    }

    public function testActorWithNoAccessibleGroupSeesNoHosts(): void
    {
        $pollerId = $this->createPoller('Central');
        $this->createHost('any-host', $pollerId);

        $actorId = new UserId(42);
        // No entry in $this->accessGroupRepository->groupIdsByUserId: the actor belongs to no group.

        $criteria = HostCriteria::forActor(TestActingUsers::restricted($actorId->value));

        self::assertCount(0, iterator_to_array($this->repository->findAll($criteria)));

        $paginated = $this->repository->findAll($criteria->withPagination(new Pagination(1, 10)));
        self::assertInstanceOf(InMemoryPaginator::class, $paginated, 'Pagination metadata must survive an empty ACL result.');
        self::assertSame(0, $paginated->getTotalItems());
        self::assertCount(0, iterator_to_array($paginated));
    }

    public function testActorSeesOnlyHostsAccessibleThroughItsGroups(): void
    {
        $pollerId = $this->createPoller('Central');
        $accessibleId = $this->createHost('accessible-host', $pollerId);
        $this->createHost('restricted-host', $pollerId);

        $actorId = new UserId(43);
        $groupId = 501;
        $this->accessGroupRepository->groupIdsByUserId[$actorId->value] = [$groupId];
        $this->linkHostToAcl($accessibleId, $groupId);
        // The restricted host is deliberately not linked to any centreon_acl row for this group.

        $hosts = iterator_to_array($this->repository->findAll(HostCriteria::forActor(TestActingUsers::restricted($actorId->value))));

        self::assertCount(1, $hosts);
        self::assertSame($accessibleId, $hosts[0]->id()->value);
    }

    public function testAnUnrestrictedActorSeesEveryHostRegardlessOfAcl(): void
    {
        $pollerId = $this->createPoller('Central');
        $this->createHost('unrestricted-host', $pollerId);

        // No entry in $this->accessGroupRepository->groupIdsByUserId: scoped, this user would see nothing.
        self::assertCount(1, iterator_to_array($this->repository->findAll(HostCriteria::forActor(TestActingUsers::unrestricted(42)))));
    }

    public function testAnUnscopedCriteriaSeesEveryHostRegardlessOfAcl(): void
    {
        // An unscoped criteria carries no ACL scoping at all.
        $pollerId = $this->createPoller('Central');
        $this->createHost('unrestricted-host', $pollerId);

        self::assertCount(1, iterator_to_array($this->repository->findAll(HostCriteria::unscoped())));
    }

    public function testUpdateActivationStatusPersistsTheFlag(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-01', $pollerId, activated: true);

        $this->repository->updateActivationStatus(new HostId($hostId), false);
        self::assertSame('0', $this->connection->fetchOne('SELECT host_activate FROM host WHERE host_id = ?', [$hostId]));

        $this->repository->updateActivationStatus(new HostId($hostId), true);
        self::assertSame('1', $this->connection->fetchOne('SELECT host_activate FROM host WHERE host_id = ?', [$hostId]));
    }

    public function testUpdateActivationStatusNeverTogglesAHostTemplate(): void
    {
        // host_register = '0'; the guard makes the UPDATE match no row -> silent no-op by contract.
        $templateId = $this->createHostTemplate('generic-template');
        $before = $this->connection->fetchOne('SELECT host_activate FROM host WHERE host_id = ?', [$templateId]);

        $this->repository->updateActivationStatus(new HostId($templateId), false);

        self::assertSame($before, $this->connection->fetchOne('SELECT host_activate FROM host WHERE host_id = ?', [$templateId]));
    }

    public function testUpdatePersistsTheHostColumns(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-01', $pollerId, alias: 'srv01', address: '10.0.0.1');
        $before = $this->findHost($hostId);

        $this->repository->update($before->with(
            name: new HostName('server-renamed'),
            alias: null,
            address: new HostAddress('10.0.0.9'),
            snmpVersion: SnmpVersionEnum::TwoC,
            snmpCommunity: new SnmpCommunity('public'),
            activated: false,
            schedulingOptions: $before->schedulingOptions->with(
                maxCheckAttempts: 5,
                normalCheckInterval: 10,
                activeCheckEnabled: TriStateEnum::False,
            ),
            dataProcessing: $before->dataProcessing->with(
                checkFreshness: TriStateEnum::True,
                freshnessThreshold: 120,
                flapDetectionEnabled: TriStateEnum::UseDefault,
                eventHandlerArgs: ['one', 'two'],
            ),
        ));

        $after = $this->findHost($hostId);
        self::assertSame('server-renamed', $after->name->value);
        self::assertNull($after->alias);
        self::assertSame('10.0.0.9', $after->address->value);
        self::assertSame(SnmpVersionEnum::TwoC, $after->snmpVersion);
        self::assertSame('public', $after->snmpCommunity?->value);
        self::assertFalse($after->activated);
        self::assertSame(5, $after->schedulingOptions->maxCheckAttempts);
        self::assertSame(10, $after->schedulingOptions->normalCheckInterval);
        self::assertSame(TriStateEnum::False, $after->schedulingOptions->activeCheckEnabled);
        self::assertSame(TriStateEnum::True, $after->dataProcessing->checkFreshness);
        self::assertSame(120, $after->dataProcessing->freshnessThreshold);
        self::assertSame(TriStateEnum::UseDefault, $after->dataProcessing->flapDetectionEnabled);
        self::assertSame(['one', 'two'], $after->dataProcessing->eventHandlerArgs);
    }

    public function testUpdateReplacesTheSeverityAndKeepsTheCategories(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-01', $pollerId);
        $categoryId = $this->createHostCategory('Production');
        $oldSeverityId = $this->createHostSeverity('Critical', level: 1);
        $newSeverityId = $this->createHostSeverity('Minor', level: 4);
        $this->linkHostToCategory($hostId, $categoryId);
        $this->linkHostToCategory($hostId, $oldSeverityId);

        $this->repository->update($this->findHost($hostId)->with(severityId: new HostSeverityId($newSeverityId)));

        $after = $this->findHost($hostId);
        self::assertSame($newSeverityId, $after->severityId?->value);
        self::assertSame([$categoryId], array_map(static fn (HostCategoryId $id): int => $id->value, iterator_to_array($after->categoryIds)));
    }

    public function testUpdateSetsASeverityOnAHostWithNone(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-01', $pollerId);
        $severityId = $this->createHostSeverity('Critical', level: 1);

        $this->repository->update($this->findHost($hostId)->with(severityId: new HostSeverityId($severityId)));

        self::assertSame($severityId, $this->findHost($hostId)->severityId?->value);
    }

    public function testAHostHoldingSeveralSeveritiesIsReadWithTheLowestLevelAndHasExtraOnes(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-01', $pollerId);
        $categoryId = $this->createHostCategory('Production');
        $minorSeverityId = $this->createHostSeverity('Minor', level: 4);
        $criticalSeverityId = $this->createHostSeverity('Critical', level: 1);
        foreach ([$categoryId, $minorSeverityId, $criticalSeverityId] as $linkedId) {
            $this->linkHostToCategory($hostId, $linkedId);
        }

        self::assertSame($criticalSeverityId, $this->findHost($hostId)->severityId?->value);
        self::assertTrue($this->repository->hasExtraSeverities(new HostId($hostId), new HostSeverityId($criticalSeverityId)));
        self::assertTrue($this->repository->hasExtraSeverities(new HostId($hostId), null));
    }

    public function testAHostHoldingSeveralSeveritiesOfTheSameLevelIsReadWithTheLowestId(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-01', $pollerId);
        $firstSeverityId = $this->createHostSeverity('Critical', level: 1);
        $secondSeverityId = $this->createHostSeverity('Urgent', level: 1);
        $this->linkHostToCategory($hostId, $secondSeverityId);
        $this->linkHostToCategory($hostId, $firstSeverityId);

        self::assertSame($firstSeverityId, $this->findHost($hostId)->severityId?->value);
    }

    public function testAHostHoldingOneSeverityHasNoExtraOnes(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-01', $pollerId);
        $categoryId = $this->createHostCategory('Production');
        $severityId = $this->createHostSeverity('Critical', level: 1);
        $this->linkHostToCategory($hostId, $categoryId);
        $this->linkHostToCategory($hostId, $severityId);

        self::assertFalse($this->repository->hasExtraSeverities(new HostId($hostId), new HostSeverityId($severityId)));
        self::assertTrue($this->repository->hasExtraSeverities(new HostId($hostId), null));
        self::assertFalse($this->repository->hasExtraSeverities(new HostId($this->createHost('server-02', $pollerId)), null));
    }

    public function testUpdateLeavesASingleSeverityOnAHostHoldingSeveral(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-01', $pollerId);
        $firstSeverityId = $this->createHostSeverity('Critical', level: 1);
        $secondSeverityId = $this->createHostSeverity('Minor', level: 4);
        $this->linkHostToCategory($hostId, $firstSeverityId);
        $this->linkHostToCategory($hostId, $secondSeverityId);

        $this->repository->update($this->findHost($hostId)->with(severityId: new HostSeverityId($secondSeverityId)));

        self::assertSame($secondSeverityId, $this->findHost($hostId)->severityId?->value);
        self::assertFalse($this->repository->hasExtraSeverities(new HostId($hostId), new HostSeverityId($secondSeverityId)));
    }

    public function testUpdateClearsTheSeverityWithNull(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-01', $pollerId);
        $categoryId = $this->createHostCategory('Production');
        $severityId = $this->createHostSeverity('Critical', level: 1);
        $this->linkHostToCategory($hostId, $categoryId);
        $this->linkHostToCategory($hostId, $severityId);

        $this->repository->update($this->findHost($hostId)->with(severityId: null));

        $after = $this->findHost($hostId);
        self::assertNull($after->severityId);
        self::assertCount(1, $after->categoryIds);
    }

    public function testUpdateClearsAnOptionalValueWithNull(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-01', $pollerId);
        $host = $this->findHost($hostId);
        $this->repository->update($host->with(
            snmpCommunity: new SnmpCommunity('public'),
            timezoneId: new TimezoneId($this->createTimezone('Europe/Paris')),
        ));

        $this->repository->update($this->findHost($hostId)->with(snmpCommunity: null, timezoneId: null));

        $row = $this->connection->fetchAssociative(
            'SELECT host_snmp_community, host_location FROM host WHERE host_id = ?',
            [$hostId],
        );
        self::assertSame(['host_snmp_community' => null, 'host_location' => null], $row);
    }

    public function testUpdatePersistsExtendedInformationsAndTheNotificationColumns(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-01', $pollerId);
        $before = $this->findHost($hostId);
        $iconId = $this->createImage('server.png');

        $this->repository->update($before->with(
            extendedInformations: new ExtendedInformations(
                noteUrl: 'https://example.com/notes',
                note: 'a note',
                actionUrl: null,
                iconId: new MediaId($iconId),
                altIcon: 'server icon',
                comment: 'a comment',
                geoCoordinates: GeoCoordinates::fromString('48.8566,2.3522'),
            ),
            notifications: new Notifications(
                enabled: TriStateEnum::True,
                contactIds: new Collection([], NotificationContactId::class),
                contactGroupIds: new Collection([], ContactGroupId::class),
                options: [NotificationOptionEnum::Down],
                interval: 15,
                periodId: null,
                firstDelay: 2,
                recoveryDelay: null,
                contactAdditiveInheritance: false,
                contactGroupAdditiveInheritance: false,
            ),
        ));

        $after = $this->findHost($hostId);
        $extendedInformations = $after->extendedInformations;
        self::assertNotNull($extendedInformations);
        self::assertSame('https://example.com/notes', $extendedInformations->noteUrl);
        self::assertSame('a note', $extendedInformations->note);
        self::assertNull($extendedInformations->actionUrl);
        self::assertSame('server icon', $extendedInformations->altIcon);
        self::assertSame('a comment', $extendedInformations->comment);
        self::assertSame('48.8566,2.3522', (string) $extendedInformations->geoCoordinates);
        self::assertSame(
            [$iconId],
            $this->connection->fetchFirstColumn('SELECT ehi_icon_image FROM extended_host_information WHERE host_host_id = ?', [$hostId]),
        );
        $row = $this->connection->fetchAssociative(
            'SELECT host_notifications_enabled, host_notification_options, host_notification_interval, host_first_notification_delay
             FROM host WHERE host_id = ?',
            [$hostId],
        );
        self::assertSame(
            [
                'host_notifications_enabled' => '1',
                'host_notification_options' => 'd',
                'host_notification_interval' => 15,
                'host_first_notification_delay' => 2,
            ],
            $row,
        );
    }

    public function testFindOneToleratesLegacyNotificationOptionsCombiningNone(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-01', $pollerId);
        $this->connection->update('host', ['host_notification_options' => 'd, u,n'], ['host_id' => $hostId]);

        $notifications = $this->findHost($hostId)->notifications;

        self::assertNotNull($notifications);
        self::assertSame(
            [NotificationOptionEnum::Down, NotificationOptionEnum::Unreachable],
            $notifications->options,
        );
    }

    public function testFindOneReadsBlankSnmpFieldsAsNull(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-01', $pollerId);
        $this->connection->update('host', ['host_snmp_version' => ' ', 'host_snmp_community' => '  '], ['host_id' => $hostId]);

        $host = $this->findHost($hostId);

        self::assertNull($host->snmpVersion);
        self::assertNull($host->snmpCommunity);
    }

    public function testAHostWithAnUnknownSnmpVersionFailsToLoad(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-01', $pollerId);
        $this->connection->update('host', ['host_snmp_version' => 'v9'], ['host_id' => $hostId]);

        $this->expectException(\ValueError::class);

        $this->findHost($hostId);
    }

    public function testUpdateKeepsTheNotificationsOfALoadedHost(): void
    {
        $pollerId = $this->createPoller('Central');
        $contactId = $this->createContact('alice');
        $host = $this->hostWithNotifications($pollerId, new Notifications(
            enabled: TriStateEnum::True,
            contactIds: new Collection([new NotificationContactId($contactId)], NotificationContactId::class),
            contactGroupIds: new Collection([], ContactGroupId::class),
            options: [NotificationOptionEnum::Down, NotificationOptionEnum::Recovery],
            interval: 15,
            firstDelay: 2,
        ));
        $this->repository->add($host);
        $before = $this->findHost($host->id()->value);
        self::assertNotNull($before->notifications);

        $this->repository->update($before->with(name: new HostName('server-renamed')));

        $after = $this->findHost($host->id()->value);
        self::assertNotNull($after->notifications);
        self::assertTrue($after->notifications->equals($before->notifications));
        self::assertSame(
            [$contactId],
            array_map(
                static fn (NotificationContactId $id): int => $id->value,
                $after->notifications->contactIds->toArray(),
            ),
        );
    }

    public function testUpdateCreatesTheExtendedInformationRowWhenTheHostHasNone(): void
    {
        $pollerId = $this->createPoller('Central');
        $this->connection->insert('host', [
            'host_name' => 'no-extended-info-host',
            'host_address' => '127.0.0.1',
            'host_activate' => '1',
            'host_register' => '1',
        ]);
        $hostId = (int) $this->connection->lastInsertId();
        $this->connection->insert('ns_host_relation', ['host_host_id' => $hostId, 'nagios_server_id' => $pollerId]);

        $this->repository->update($this->findHost($hostId)->with(
            extendedInformations: new ExtendedInformations(note: 'created on update'),
        ));

        self::assertSame(
            ['created on update'],
            $this->connection->fetchFirstColumn('SELECT ehi_notes FROM extended_host_information WHERE host_host_id = ?', [$hostId]),
        );
    }

    public function testUpdateClearsTheExtendedInformationsWithoutAddingARow(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-01', $pollerId);
        $this->repository->update($this->findHost($hostId)->with(
            extendedInformations: new ExtendedInformations(note: 'a note', altIcon: 'an icon'),
        ));

        $this->repository->update($this->findHost($hostId)->with(extendedInformations: new ExtendedInformations()));

        self::assertSame(
            [['ehi_notes' => null, 'ehi_icon_image_alt' => null]],
            $this->connection->fetchAllAssociative(
                'SELECT ehi_notes, ehi_icon_image_alt FROM extended_host_information WHERE host_host_id = ?',
                [$hostId],
            ),
        );
    }

    public function testUpdateMovesTheHostToAnotherPoller(): void
    {
        $firstPollerId = $this->createPoller('Central');
        $secondPollerId = $this->createPoller('Remote');
        $hostId = $this->createHost('server-01', $firstPollerId);

        $this->repository->update($this->findHost($hostId)->with(pollerId: new PollerId($secondPollerId)));

        self::assertSame(
            [$secondPollerId],
            $this->intColumn('SELECT nagios_server_id FROM ns_host_relation WHERE host_host_id = ?', $hostId),
        );
    }

    public function testUpdateLeavesTheRelationsAndTheMacrosUntouched(): void
    {
        $pollerId = $this->createPoller('Central');
        $groupId = $this->createHostGroup('Linux servers');
        $templateId = $this->createHostTemplate('generic-host');
        $hostId = $this->createHost('server-01', $pollerId);
        $this->linkHostToGroup($hostId, $groupId);
        $this->linkHostToTemplate($hostId, $templateId);
        $this->insertHostMacro($hostId, '$_HOSTPORT$', '161', false, 0);

        $this->repository->update($this->findHost($hostId)->with(name: new HostName('server-renamed')));

        $after = $this->findHost($hostId);
        self::assertSame([$groupId], array_map(static fn (HostGroupId $id): int => $id->value, $after->hostGroupIds->toArray()));
        self::assertSame([$templateId], array_map(static fn (HostTemplateId $id): int => $id->value, $after->templateIds->toArray()));
        self::assertCount(1, $after->checkOptions->macros);
    }

    public function testUpdateNeverTouchesAHostTemplate(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-01', $pollerId);
        $templateId = $this->createHostTemplate('generic-template');
        $this->connection->insert('extended_host_information', ['host_host_id' => $templateId, 'ehi_notes' => 'template note']);
        $host = $this->findHost($hostId);
        $this->setHostId($host, $templateId);

        $this->repository->update($host->with(
            name: new HostName('hijacked'),
            extendedInformations: new ExtendedInformations(note: 'hijacked'),
        ));

        self::assertSame(
            ['host_name' => 'generic-template'],
            $this->connection->fetchAssociative('SELECT host_name FROM host WHERE host_id = ?', [$templateId]),
        );
        self::assertSame(
            'template note',
            $this->connection->fetchOne('SELECT ehi_notes FROM extended_host_information WHERE host_host_id = ?', [$templateId]),
        );
    }

    public function testUpdateOnAnUnknownIdWritesNothing(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-01', $pollerId);
        $unknownId = $hostId + 1000;
        $host = $this->findHost($hostId);
        $this->setHostId($host, $unknownId);

        $this->repository->update($host->with(
            name: new HostName('ghost'),
            extendedInformations: new ExtendedInformations(note: 'orphan'),
        ));

        /** @var int|string $hostCount */
        $hostCount = $this->connection->fetchOne('SELECT COUNT(*) FROM host WHERE host_id = ?', [$unknownId]);
        /** @var int|string $extendedInfoCount */
        $extendedInfoCount = $this->connection->fetchOne('SELECT COUNT(*) FROM extended_host_information WHERE host_host_id = ?', [$unknownId]);
        self::assertSame(0, (int) $hostCount);
        self::assertSame(0, (int) $extendedInfoCount);
        self::assertSame('server-01', $this->findHost($hostId)->name->value);
    }

    public function testUpdateOfOneFieldKeepsEveryOtherFieldOfTheLoadedHost(): void
    {
        $pollerId = $this->createPoller('Central');
        $commandId = $this->createCheckCommand('check_ping');
        $hostId = $this->createHost('server-01', $pollerId);
        $this->connection->update('host', [
            'host_snmp_community' => 'public',
            'host_snmp_version' => '2c',
            'host_max_check_attempts' => 7,
            'host_check_interval' => 9,
            'command_command_id' => $commandId,
            'command_command_id_arg1' => '!a!b',
            'host_comment' => 'my comment',
            'host_freshness_threshold' => 120,
            'host_notifications_enabled' => '1',
            'host_notification_interval' => 15,
        ], ['host_id' => $hostId]);
        $this->connection->update('extended_host_information', ['ehi_notes' => 'my note'], ['host_host_id' => $hostId]);

        $columns = 'host_snmp_community, host_snmp_version, host_max_check_attempts, host_check_interval,
            command_command_id, command_command_id_arg1, host_comment, host_freshness_threshold,
            host_notifications_enabled, host_notification_interval';
        $before = $this->connection->fetchAssociative(sprintf('SELECT %s FROM host WHERE host_id = ?', $columns), [$hostId]);

        $this->repository->update($this->findHost($hostId)->with(name: new HostName('server-renamed')));

        self::assertSame('server-renamed', $this->findHost($hostId)->name->value);
        self::assertSame($before, $this->connection->fetchAssociative(sprintf('SELECT %s FROM host WHERE host_id = ?', $columns), [$hostId]));
        self::assertSame(
            'my note',
            $this->connection->fetchOne('SELECT ehi_notes FROM extended_host_information WHERE host_host_id = ?', [$hostId]),
        );
    }

    public function testAddPersistsTheHostAndItsRelations(): void
    {
        $pollerId = $this->createPoller('Central');
        $groupId = $this->createHostGroup('Linux servers');

        $host = new Host(
            id: null,
            name: new HostName('server-01'),
            alias: new HostAlias('srv01'),
            address: new HostAddress('10.0.0.1'),
            activated: true,
            pollerId: new PollerId($pollerId),
            templateIds: new Collection([], HostTemplateId::class),
            hostGroupIds: new Collection([new HostGroupId($groupId)], HostGroupId::class),
        );

        $this->repository->add($host);

        self::assertGreaterThan(0, $host->id()->value);

        $hosts = iterator_to_array($this->repository->findAll(HostCriteria::unscoped()));
        self::assertCount(1, $hosts);
        $persisted = array_values($hosts)[0];
        self::assertSame('server-01', $persisted->name->value);
        self::assertSame('srv01', $persisted->alias?->value);
        self::assertSame('10.0.0.1', $persisted->address->value);
        self::assertSame($pollerId, $persisted->pollerId->value);
        self::assertSame([$groupId], array_map(static fn (HostGroupId $id): int => $id->value, $persisted->hostGroupIds->toArray()));

        // Every host gets a companion row here, even with no optional field set.
        /** @var int|string $extendedInfoCount */
        $extendedInfoCount = $this->connection->fetchOne(
            'SELECT COUNT(*) FROM extended_host_information WHERE host_host_id = ?',
            [$host->id()->value],
        );
        self::assertSame(1, (int) $extendedInfoCount);
    }

    public function testAddPersistsTheDataProcessingColumns(): void
    {
        $pollerId = $this->createPoller('Central');

        $host = new Host(
            id: null,
            name: new HostName('server-dp'),
            alias: null,
            address: new HostAddress('10.0.0.2'),
            activated: true,
            pollerId: new PollerId($pollerId),
            templateIds: new Collection([], HostTemplateId::class),
            hostGroupIds: new Collection([], HostGroupId::class),
            dataProcessing: new DataProcessing(
                checkFreshness: TriStateEnum::True,
                flapDetectionEnabled: TriStateEnum::False,
                eventHandlerEnabled: TriStateEnum::UseDefault,
                acknowledgmentTimeout: 15,
                freshnessThreshold: 120,
                lowFlapThreshold: 10,
                highFlapThreshold: 60,
                eventHandlerArgs: ['warn', 'crit'],
            ),
        );

        $this->repository->add($host);

        /** @var array<string, mixed> $row */
        $row = $this->connection->fetchAssociative(
            'SELECT host_check_freshness, host_flap_detection_enabled, host_event_handler_enabled,
                    host_acknowledgement_timeout, host_freshness_threshold, host_low_flap_threshold,
                    host_high_flap_threshold, command_command_id2, command_command_id_arg2
               FROM host WHERE host_id = ?',
            [$host->id()->value],
        );

        // Three-state directives are stored as the DB column values '0'/'1'/'2'.
        self::assertSame('1', $row['host_check_freshness']);
        self::assertSame('0', $row['host_flap_detection_enabled']);
        self::assertSame('2', $row['host_event_handler_enabled']);
        // Integer columns come back as int (enum columns above come back as string); assert without
        // a cast, which PHPStan rejects on a mixed value.
        self::assertSame(15, $row['host_acknowledgement_timeout']);
        self::assertSame(120, $row['host_freshness_threshold']);
        self::assertSame(10, $row['host_low_flap_threshold']);
        self::assertSame(60, $row['host_high_flap_threshold']);
        self::assertNull($row['command_command_id2']);
        self::assertSame('!warn!crit', $row['command_command_id_arg2']);
    }

    public function testAddPersistsTheEventHandlerCommandAndArgs(): void
    {
        $pollerId = $this->createPoller('Central');
        $this->connection->insert('command', [
            'command_id' => 2,
            'command_name' => 'event-handler',
            'command_line' => '$USER1$/handle',
            'command_type' => 2,
            'enable_shell' => '0',
            'command_activate' => '1',
            'command_locked' => '0',
        ]);

        $host = new Host(
            id: null,
            name: new HostName('server-eh'),
            alias: null,
            address: new HostAddress('10.0.0.3'),
            activated: true,
            pollerId: new PollerId($pollerId),
            templateIds: new Collection([], HostTemplateId::class),
            hostGroupIds: new Collection([], HostGroupId::class),
            dataProcessing: new DataProcessing(
                eventHandlerCommandId: new CommandId(2),
                eventHandlerArgs: ['-w', '80'],
            ),
        );

        $this->repository->add($host);

        /** @var array<string, mixed> $row */
        $row = $this->connection->fetchAssociative(
            'SELECT command_command_id2, command_command_id_arg2 FROM host WHERE host_id = ?',
            [$host->id()->value],
        );

        self::assertSame(2, $row['command_command_id2']);
        // Arguments (validated free of the '!' delimiter upstream) are stored as a plain '!'-join.
        self::assertSame('!-w!80', $row['command_command_id_arg2']);
    }

    public function testAddPersistsExtendedInformations(): void
    {
        $pollerId = $this->createPoller('Central');
        $imgId = $this->createImage('server.png');

        $host = new Host(
            id: null,
            name: new HostName('server-02'),
            alias: null,
            address: new HostAddress('10.0.0.2'),
            activated: true,
            pollerId: new PollerId($pollerId),
            templateIds: new Collection([], HostTemplateId::class),
            hostGroupIds: new Collection([], HostGroupId::class),
            extendedInformations: new ExtendedInformations(
                noteUrl: 'https://example.com/notes',
                note: 'a free-text note',
                actionUrl: 'https://example.com/actions',
                iconId: new MediaId($imgId),
                altIcon: 'server icon',
                comment: 'internal comment',
                geoCoordinates: GeoCoordinates::fromString('48.8566,2.3522'),
            ),
        );

        $this->repository->add($host);

        $hostRow = $this->connection->fetchAssociative(
            'SELECT host_comment, geo_coords FROM host WHERE host_id = ?',
            [$host->id()->value],
        );
        self::assertIsArray($hostRow);
        self::assertSame('internal comment', $hostRow['host_comment']);
        self::assertSame('48.8566,2.3522', $hostRow['geo_coords']);

        $extendedInfoRow = $this->connection->fetchAssociative(
            'SELECT ehi_notes_url, ehi_notes, ehi_action_url, ehi_icon_image, ehi_icon_image_alt
             FROM extended_host_information WHERE host_host_id = ?',
            [$host->id()->value],
        );
        self::assertIsArray($extendedInfoRow);
        self::assertSame('https://example.com/notes', $extendedInfoRow['ehi_notes_url']);
        self::assertSame('a free-text note', $extendedInfoRow['ehi_notes']);
        self::assertSame('https://example.com/actions', $extendedInfoRow['ehi_action_url']);
        /** @var int|string $iconImage */
        $iconImage = $extendedInfoRow['ehi_icon_image'];
        self::assertSame($imgId, (int) $iconImage);
        self::assertSame('server icon', $extendedInfoRow['ehi_icon_image_alt']);
    }

    public function testAddPersistsTheSchedulingOptionsColumns(): void
    {
        $pollerId = $this->createPoller('Central');
        $timePeriodId = $this->createTimePeriod('24x7');

        $host = new Host(
            id: null,
            name: new HostName('server-scheduling'),
            alias: null,
            address: new HostAddress('10.0.0.3'),
            activated: true,
            pollerId: new PollerId($pollerId),
            templateIds: new Collection([], HostTemplateId::class),
            hostGroupIds: new Collection([], HostGroupId::class),
            schedulingOptions: new SchedulingOptions(
                checkTimeperiodId: new TimePeriodId($timePeriodId),
                maxCheckAttempts: 3,
                normalCheckInterval: 5,
                retryCheckInterval: 1,
                activeCheckEnabled: TriStateEnum::True,
                passiveCheckEnabled: TriStateEnum::False,
            ),
        );

        $this->repository->add($host);

        $row = $this->connection->fetchAssociative(
            'SELECT timeperiod_tp_id, host_max_check_attempts, host_check_interval,
                    host_retry_check_interval, host_active_checks_enabled, host_passive_checks_enabled
               FROM host WHERE host_id = ?',
            [$host->id()->value],
        );
        self::assertIsArray($row);
        /** @var int|string $timeperiodTpId */
        $timeperiodTpId = $row['timeperiod_tp_id'];
        /** @var int|string $maxCheckAttempts */
        $maxCheckAttempts = $row['host_max_check_attempts'];
        /** @var int|string $checkInterval */
        $checkInterval = $row['host_check_interval'];
        /** @var int|string $retryCheckInterval */
        $retryCheckInterval = $row['host_retry_check_interval'];
        self::assertSame($timePeriodId, (int) $timeperiodTpId);
        self::assertSame(3, (int) $maxCheckAttempts);
        self::assertSame(5, (int) $checkInterval);
        self::assertSame(1, (int) $retryCheckInterval);
        // Three-state directives are stored as the DB column values '0'/'1'/'2'.
        self::assertSame('1', $row['host_active_checks_enabled']);
        self::assertSame('0', $row['host_passive_checks_enabled']);
    }

    public function testAddPersistsTheDefaultSchedulingOptions(): void
    {
        $pollerId = $this->createPoller('Central');

        $host = new Host(
            id: null,
            name: new HostName('server-scheduling-default'),
            alias: null,
            address: new HostAddress('10.0.0.4'),
            activated: true,
            pollerId: new PollerId($pollerId),
            templateIds: new Collection([], HostTemplateId::class),
            hostGroupIds: new Collection([], HostGroupId::class),
        );

        $this->repository->add($host);

        $row = $this->connection->fetchAssociative(
            'SELECT timeperiod_tp_id, host_max_check_attempts, host_check_interval,
                    host_retry_check_interval, host_active_checks_enabled, host_passive_checks_enabled
               FROM host WHERE host_id = ?',
            [$host->id()->value],
        );
        self::assertIsArray($row);
        self::assertNull($row['timeperiod_tp_id']);
        self::assertNull($row['host_max_check_attempts']);
        self::assertNull($row['host_check_interval']);
        self::assertNull($row['host_retry_check_interval']);
        self::assertSame('2', $row['host_active_checks_enabled']);
        self::assertSame('2', $row['host_passive_checks_enabled']);
    }

    public function testAddPersistsTheCheckCommandAndItsEncodedArguments(): void
    {
        $pollerId = $this->createPoller('Central');
        $commandId = $this->createCheckCommand('check_ping');

        $host = new Host(
            id: null,
            name: new HostName('server-check'),
            alias: null,
            address: new HostAddress('10.0.0.2'),
            activated: true,
            pollerId: new PollerId($pollerId),
            templateIds: new Collection([], HostTemplateId::class),
            hostGroupIds: new Collection([], HostGroupId::class),
            checkOptions: new CheckOptions(new CommandId($commandId), ['-H 10.0.0.2', "line1\nline2\tcol\rret"]),
        );

        $this->repository->add($host);

        /** @var array{command_command_id: int, command_command_id_arg1: string} $row */
        $row = $this->connection->fetchAssociative(
            'SELECT command_command_id, command_command_id_arg1 FROM host WHERE host_id = ?',
            [$host->id()->value],
        );

        self::assertSame($commandId, (int) $row['command_command_id']);
        // Bang-joined, with newline/tab/carriage-return stored as #BR#/#T#/#R# (legacy CentreonHost::insert).
        self::assertSame('!-H 10.0.0.2!line1#BR#line2#T#col#R#ret', $row['command_command_id_arg1']);
    }

    public function testAddPersistsCustomMacros(): void
    {
        $pollerId = $this->createPoller('Central');

        $host = new Host(
            id: null,
            name: new HostName('server-macros'),
            alias: null,
            address: new HostAddress('10.0.0.4'),
            activated: true,
            pollerId: new PollerId($pollerId),
            templateIds: new Collection([], HostTemplateId::class),
            hostGroupIds: new Collection([], HostGroupId::class),
            checkOptions: new CheckOptions(null, macros: [
                new HostMacro(new HostMacroName('community'), 'public', isPassword: false),
                new HostMacro(new HostMacroName('secret'), 'secret::vault::x', isPassword: true),
            ]),
        );

        $this->repository->add($host);

        /** @var list<array{host_macro_name: string, host_macro_value: string, is_password: ?string, description: ?string, macro_order: int|string|null}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT host_macro_name, host_macro_value, is_password, description, macro_order
             FROM on_demand_macro_host WHERE host_host_id = ? ORDER BY host_macro_id',
            [$host->id()->value],
        );

        self::assertCount(2, $rows);
        self::assertSame('$_HOSTCOMMUNITY$', $rows[0]['host_macro_name']);
        self::assertSame('public', $rows[0]['host_macro_value']);
        self::assertNull($rows[0]['is_password']);
        // Dropped properties are left to their column default.
        self::assertNull($rows[0]['description']);
        self::assertSame('$_HOSTSECRET$', $rows[1]['host_macro_name']);
        self::assertSame(1, (int) $rows[1]['is_password']);
        self::assertSame([0, 0], array_map(static fn (array $row): int => (int) $row['macro_order'], $rows));
    }

    public function testAddLeavesTheCheckCommandNullWhenNoneIsSet(): void
    {
        $pollerId = $this->createPoller('Central');

        $host = new Host(
            id: null,
            name: new HostName('server-nocheck'),
            alias: null,
            address: new HostAddress('10.0.0.5'),
            activated: true,
            pollerId: new PollerId($pollerId),
            templateIds: new Collection([], HostTemplateId::class),
            hostGroupIds: new Collection([], HostGroupId::class),
        );

        $this->repository->add($host);

        /** @var array{command_command_id: ?int, command_command_id_arg1: ?string} $row */
        $row = $this->connection->fetchAssociative(
            'SELECT command_command_id, command_command_id_arg1 FROM host WHERE host_id = ?',
            [$host->id()->value],
        );

        self::assertNull($row['command_command_id']);
        self::assertNull($row['command_command_id_arg1']);
    }

    public function testItMapsAHostWithoutAnIconToANullIconId(): void
    {
        $pollerId = $this->createPoller('Central');
        $this->createHost('no-icon-host', $pollerId);

        $host = iterator_to_array($this->repository->findAll(HostCriteria::unscoped()))[0];

        self::assertNull($host->extendedInformations?->iconId);
    }

    public function testItMapsAHostIconIdFromExtendedHostInformation(): void
    {
        $pollerId = $this->createPoller('Central');
        $imgId = $this->createImage('server.png');
        $this->createHost('iconed-host', $pollerId, iconId: $imgId);

        $host = iterator_to_array($this->repository->findAll(HostCriteria::unscoped()))[0];

        self::assertNotNull($host->extendedInformations?->iconId);
        self::assertSame($imgId, $host->extendedInformations->iconId->value);
    }

    public function testItStillReturnsAHostMissingItsExtendedInformationRow(): void
    {
        // Legacy always inserts this companion row today, but nothing guarantees every host in
        // every real database has it (pre-existing data, a non-standard insert path). The join
        // must stay a LEFT JOIN so such a host still appears, just without an icon, instead of
        // silently vanishing from the listing.
        $pollerId = $this->createPoller('Central');
        $this->connection->insert('host', [
            'host_name' => 'no-extended-info-host',
            'host_address' => '127.0.0.1',
            'host_activate' => '1',
            'host_register' => '1',
        ]);
        $hostId = (int) $this->connection->lastInsertId();
        $this->connection->insert('ns_host_relation', [
            'host_host_id' => $hostId,
            'nagios_server_id' => $pollerId,
        ]);

        $hosts = iterator_to_array($this->repository->findAll(HostCriteria::unscoped()));

        self::assertCount(1, $hosts);
        self::assertSame($hostId, $hosts[0]->id()->value);
        self::assertNull($hosts[0]->extendedInformations?->iconId);
    }

    public function testIsNameUsedByHostOrTemplateFindsAHostByExactName(): void
    {
        $pollerId = $this->createPoller('Central');
        $this->createHost('server-01', $pollerId);

        self::assertTrue($this->repository->isNameUsedByHostOrTemplate(new HostName('server-01')));
        self::assertFalse($this->repository->isNameUsedByHostOrTemplate(new HostName('server-02')));
    }

    /**
     * Name uniqueness spans hosts AND host templates in legacy — both share the `host` table
     * and the same uniqueness rule, so a host template with this name must also count as a match.
     */
    public function testIsNameUsedByHostOrTemplateFindsAHostTemplateWithTheSameName(): void
    {
        $this->createHostTemplate('shared-name');

        self::assertTrue($this->repository->isNameUsedByHostOrTemplate(new HostName('shared-name')));
    }

    public function testIsNameUsedByHostOrTemplateLeavesTheExcludedHostOut(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-01', $pollerId);
        $otherHostId = $this->createHost('server-02', $pollerId);

        self::assertFalse($this->repository->isNameUsedByHostOrTemplate(new HostName('SERVER-01'), new HostId($hostId)));
        self::assertTrue($this->repository->isNameUsedByHostOrTemplate(new HostName('server-01'), new HostId($otherHostId)));
    }

    public function testAddPersistsTheSnmpAndTimezoneColumns(): void
    {
        $pollerId = $this->createPoller('Central');
        $timezoneId = $this->createTimezone('Europe/Paris');

        $host = new Host(
            id: null,
            name: new HostName('server-snmp'),
            alias: new HostAlias('srv-snmp'),
            address: new HostAddress('10.0.0.1'),
            activated: true,
            pollerId: new PollerId($pollerId),
            templateIds: new Collection([], HostTemplateId::class),
            hostGroupIds: new Collection([], HostGroupId::class),
            snmpVersion: SnmpVersionEnum::TwoC,
            snmpCommunity: new SnmpCommunity('public'),
            timezoneId: new TimezoneId($timezoneId),
        );

        $this->repository->add($host);

        $row = $this->connection->fetchAssociative(
            'SELECT host_snmp_version, host_snmp_community, host_location FROM host WHERE host_id = ?',
            [$host->id()->value],
        );
        self::assertIsArray($row);
        self::assertSame('2c', $row['host_snmp_version']);
        self::assertSame('public', $row['host_snmp_community']);
        // `host_location` is the timezone column, despite its name.
        /** @var int|string $location */
        $location = $row['host_location'];
        self::assertSame($timezoneId, (int) $location);
    }

    public function testAddPersistsAVaultReferenceAsTheSnmpCommunity(): void
    {
        $pollerId = $this->createPoller('Central');
        $path = 'secret::hashicorp_vault::monitoring/hosts/3f2a::_HOSTSNMPCOMMUNITY';

        $host = new Host(
            id: null,
            name: new HostName('server-vault'),
            alias: null,
            address: new HostAddress('10.0.0.2'),
            activated: true,
            pollerId: new PollerId($pollerId),
            templateIds: new Collection([], HostTemplateId::class),
            hostGroupIds: new Collection([], HostGroupId::class),
            snmpCommunity: new SnmpCommunity($path),
        );

        $this->repository->add($host);

        self::assertSame($path, $this->connection->fetchOne(
            'SELECT host_snmp_community FROM host WHERE host_id = ?',
            [$host->id()->value],
        ));
    }

    public function testAddPersistsTemplatesInContiguousOrder(): void
    {
        $pollerId = $this->createPoller('Central');
        $firstTemplateId = $this->createHostTemplate('generic-active-host');
        $secondTemplateId = $this->createHostTemplate('generic-passive-host');

        $host = new Host(
            id: null,
            name: new HostName('server-templated'),
            alias: null,
            address: new HostAddress('10.0.0.3'),
            activated: true,
            pollerId: new PollerId($pollerId),
            templateIds: new Collection(
                [new HostTemplateId($secondTemplateId), new HostTemplateId($firstTemplateId)],
                HostTemplateId::class,
            ),
            hostGroupIds: new Collection([], HostGroupId::class),
        );

        $this->repository->add($host);

        /** @var list<array{host_tpl_id: int|string, order: int|string}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT host_tpl_id, `order` FROM host_template_relation WHERE host_host_id = ? ORDER BY `order`',
            [$host->id()->value],
        );
        self::assertSame(
            [[$secondTemplateId, 0], [$firstTemplateId, 1]],
            array_map(static fn (array $row): array => [(int) $row['host_tpl_id'], (int) $row['order']], $rows),
        );
    }

    public function testAddPersistsCategoriesAndSeverityIntoTheSameTable(): void
    {
        $pollerId = $this->createPoller('Central');
        $categoryId = $this->createHostCategory('Production');
        $severityId = $this->createHostSeverity('Critical', level: 1);

        $host = new Host(
            id: null,
            name: new HostName('server-categorised'),
            alias: null,
            address: new HostAddress('10.0.0.4'),
            activated: true,
            pollerId: new PollerId($pollerId),
            templateIds: new Collection([], HostTemplateId::class),
            hostGroupIds: new Collection([], HostGroupId::class),
            categoryIds: new Collection([new HostCategoryId($categoryId)], HostCategoryId::class),
            severityId: new HostSeverityId($severityId),
        );

        $this->repository->add($host);

        $linkedIds = $this->intColumn(
            'SELECT hostcategories_hc_id FROM hostcategories_relation WHERE host_host_id = ? ORDER BY hostcategories_hc_id',
            $host->id()->value,
        );
        sort($linkedIds);
        $expected = [$categoryId, $severityId];
        sort($expected);
        self::assertSame($expected, $linkedIds);
    }

    public function testAddPersistsParentAndChildRelationsInBothDirections(): void
    {
        $pollerId = $this->createPoller('Central');
        $parentId = $this->createHost('router-01', $pollerId);
        $childId = $this->createHost('vm-03', $pollerId);

        $host = new Host(
            id: null,
            name: new HostName('server-linked'),
            alias: null,
            address: new HostAddress('10.0.0.5'),
            activated: true,
            pollerId: new PollerId($pollerId),
            templateIds: new Collection([], HostTemplateId::class),
            hostGroupIds: new Collection([], HostGroupId::class),
            parentHostIds: new Collection([new HostId($parentId)], HostId::class),
            childHostIds: new Collection([new HostId($childId)], HostId::class),
        );

        $this->repository->add($host);
        $hostId = $host->id()->value;

        self::assertSame([$parentId], $this->intColumn(
            'SELECT host_parent_hp_id FROM host_hostparent_relation WHERE host_host_id = ?',
            $hostId,
        ));
        self::assertSame([$childId], $this->intColumn(
            'SELECT host_host_id FROM host_hostparent_relation WHERE host_parent_hp_id = ?',
            $hostId,
        ));
    }

    public function testFindNamesByIdsIgnoresHostTemplates(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-01', $pollerId);
        $templateId = $this->createHostTemplate('generic-active-host');

        $names = $this->repository->findNamesByIds(
            new Collection([new HostId($hostId), new HostId($templateId)], HostId::class),
        )->toArray();

        self::assertSame([$hostId], array_keys($names));
        self::assertSame('server-01', $names[$hostId]->value);
    }

    public function testFindNamesByIdsReturnsNothingForAnEmptyInput(): void
    {
        self::assertCount(0, $this->repository->findNamesByIds(new Collection([], HostId::class)));
    }

    public function testFindStoredNamesByIdsReturnsTheHostNamesAsStored(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('my host', $pollerId);
        $templateId = $this->createHostTemplate('generic-active-host');
        $namelessId = $this->createHost('', $pollerId);

        self::assertSame(
            [$hostId => 'my host'],
            $this->repository->findStoredNamesByIds(new Collection([new HostId($hostId), new HostId($templateId), new HostId($namelessId)], HostId::class)),
        );
    }

    public function testFindExistingIdsReturnsTheHostsEvenWithoutAName(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('my host', $pollerId);
        $templateId = $this->createHostTemplate('generic-active-host');
        $namelessId = $this->createHost('', $pollerId);

        self::assertEqualsCanonicalizing([$hostId, $namelessId], $this->repository->findExistingIds(
            new Collection([new HostId($hostId), new HostId($templateId), new HostId($namelessId), new HostId(999999)], HostId::class),
        ));
        self::assertSame([], $this->repository->findExistingIds(new Collection([], HostId::class)));
    }

    public function testFindStoredNamesByIdsReturnsNothingForAnEmptyInput(): void
    {
        self::assertSame([], $this->repository->findStoredNamesByIds(new Collection([], HostId::class)));
    }

    public function testFindIconIdsByIdsReturnsTheHostsOwnIconsOnly(): void
    {
        $pollerId = $this->createPoller('Central');
        $iconId = $this->createImage('server.png');
        $templateIconId = $this->createImage('template.png');
        $withIcon = $this->createHost('server-01', $pollerId, iconId: $iconId);
        $withoutIcon = $this->createHost('server-02', $pollerId);
        // An icon inherited from a template is not the host's own.
        $templateId = $this->createHostTemplate('generic-active-host');
        $this->connection->insert('extended_host_information', ['host_host_id' => $templateId, 'ehi_icon_image' => $templateIconId]);
        $this->linkHostToTemplate($withoutIcon, $templateId);

        $iconIds = $this->repository->findIconIdsByIds(
            new Collection([new HostId($withIcon), new HostId($withoutIcon), new HostId($templateId)], HostId::class),
        )->toArray();

        self::assertSame([$withIcon => $iconId], array_map(static fn (MediaId $id): int => $id->value, $iconIds));
    }

    public function testFindIconIdsByIdsReturnsNothingForAnEmptyInput(): void
    {
        self::assertCount(0, $this->repository->findIconIdsByIds(new Collection([], HostId::class)));
    }

    public function testFindAncestorIdsWalksTheWholeParentChain(): void
    {
        $pollerId = $this->createPoller('Central');
        $grandParentId = $this->createHost('core-router', $pollerId);
        $parentId = $this->createHost('edge-router', $pollerId);
        $childId = $this->createHost('server-01', $pollerId);
        $this->linkHostToParent($parentId, $grandParentId);
        $this->linkHostToParent($childId, $parentId);

        $ancestorIds = $this->ancestorIdsOf($childId);

        // Sorted, and inserted in ancestry order, hence ascending.
        self::assertSame([$grandParentId, $parentId, $childId], $ancestorIds);
    }

    public function testFindAncestorIdsTerminatesOnAnAlreadyLoopedGraph(): void
    {
        $pollerId = $this->createPoller('Central');
        $firstId = $this->createHost('host-a', $pollerId);
        $secondId = $this->createHost('host-b', $pollerId);
        $this->linkHostToParent($firstId, $secondId);
        $this->linkHostToParent($secondId, $firstId);

        self::assertSame([$firstId, $secondId], $this->ancestorIdsOf($firstId));
    }

    public function testReplaceRelationsRewritesEveryRelationOfTheHost(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-01', $pollerId);
        $oldGroupId = $this->createHostGroup('old-group');
        $newGroupId = $this->createHostGroup('new-group');
        $oldCategoryId = $this->createHostCategory('old-category');
        $newCategoryId = $this->createHostCategory('new-category');
        $severityId = $this->createHostSeverity('Critical', level: 1);
        $oldTemplateId = $this->createHostTemplate('old-template');
        $firstTemplateId = $this->createHostTemplate('first-template');
        $secondTemplateId = $this->createHostTemplate('second-template');
        $oldParentId = $this->createHost('old-parent', $pollerId);
        $newParentId = $this->createHost('new-parent', $pollerId);
        $oldChildId = $this->createHost('old-child', $pollerId);
        $newChildId = $this->createHost('new-child', $pollerId);
        $oldContactId = $this->createContact('old-contact');
        $newContactId = $this->createContact('new-contact');
        $oldContactGroupId = $this->createContactGroup('old-contact-group');
        $newContactGroupId = $this->createContactGroup('new-contact-group');
        $this->linkHostToGroup($hostId, $oldGroupId);
        $this->linkHostToCategory($hostId, $oldCategoryId);
        $this->linkHostToCategory($hostId, $severityId);
        $this->linkHostToTemplate($hostId, $oldTemplateId);
        $this->linkHostToParent($hostId, $oldParentId);
        $this->linkHostToParent($oldChildId, $hostId);
        $this->connection->insert('contact_host_relation', ['contact_id' => $oldContactId, 'host_host_id' => $hostId]);
        $this->connection->insert('contactgroup_host_relation', ['contactgroup_cg_id' => $oldContactGroupId, 'host_host_id' => $hostId]);

        $before = $this->findHost($hostId);

        $this->repository->replaceRelations($before->with(
            templateIds: new Collection([new HostTemplateId($secondTemplateId), new HostTemplateId($firstTemplateId)], HostTemplateId::class),
            hostGroupIds: new Collection([new HostGroupId($newGroupId)], HostGroupId::class),
            categoryIds: new Collection([new HostCategoryId($newCategoryId)], HostCategoryId::class),
            parentHostIds: new Collection([new HostId($newParentId)], HostId::class),
            childHostIds: new Collection([new HostId($newChildId)], HostId::class),
            notifications: ($before->notifications ?? Notifications::default())->with(
                contactIds: new Collection([new NotificationContactId($newContactId)], NotificationContactId::class),
                contactGroupIds: new Collection([new ContactGroupId($newContactGroupId)], ContactGroupId::class),
            ),
        ));

        $after = $this->findHost($hostId);
        self::assertSame([$secondTemplateId, $firstTemplateId], array_map(static fn (HostTemplateId $id): int => $id->value, $after->templateIds->toArray()));
        self::assertSame([$newGroupId], array_map(static fn (HostGroupId $id): int => $id->value, $after->hostGroupIds->toArray()));
        self::assertSame([$newCategoryId], array_map(static fn (HostCategoryId $id): int => $id->value, $after->categoryIds->toArray()));
        self::assertSame($severityId, $after->severityId?->value);
        self::assertSame([$newParentId], array_map(static fn (HostId $id): int => $id->value, $after->parentHostIds->toArray()));
        self::assertSame([$newChildId], array_map(static fn (HostId $id): int => $id->value, $after->childHostIds->toArray()));
        self::assertSame([$newContactId], array_map(static fn (NotificationContactId $id): int => $id->value, $after->notifications?->contactIds->toArray() ?? []));
        self::assertSame([$newContactGroupId], array_map(static fn (ContactGroupId $id): int => $id->value, $after->notifications?->contactGroupIds->toArray() ?? []));
    }

    public function testReplaceRelationsClearsWhatIsNotListedAnymore(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-01', $pollerId);
        $this->linkHostToGroup($hostId, $this->createHostGroup('group'));
        $this->linkHostToTemplate($hostId, $this->createHostTemplate('template'));
        $this->linkHostToParent($hostId, $this->createHost('parent', $pollerId));

        $this->repository->replaceRelations($this->findHost($hostId)->with(
            templateIds: new Collection([], HostTemplateId::class),
            hostGroupIds: new Collection([], HostGroupId::class),
            parentHostIds: new Collection([], HostId::class),
        ));

        $after = $this->findHost($hostId);
        self::assertCount(0, $after->templateIds);
        self::assertCount(0, $after->hostGroupIds);
        self::assertCount(0, $after->parentHostIds);
    }

    public function testReplaceRelationsLeavesTheMacrosAndTheOtherHostsAlone(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-01', $pollerId);
        $otherHostId = $this->createHost('server-02', $pollerId);
        $groupId = $this->createHostGroup('group');
        $this->linkHostToGroup($otherHostId, $groupId);
        $this->insertHostMacro($hostId, '$_HOSTKEPT$', 'value', false, 0);

        $this->repository->replaceRelations($this->findHost($hostId)->with(
            hostGroupIds: new Collection([new HostGroupId($groupId)], HostGroupId::class),
        ));

        self::assertSame(
            [1],
            $this->intColumn('SELECT COUNT(*) FROM on_demand_macro_host WHERE host_host_id = ?', $hostId),
        );
        self::assertSame(
            [$groupId],
            $this->intColumn('SELECT hostgroup_hg_id FROM hostgroup_relation WHERE host_host_id = ?', $otherHostId),
        );
    }

    public function testReplaceRelationsNeverTouchesAHostTemplate(): void
    {
        $pollerId = $this->createPoller('Central');
        $templateId = $this->createHostTemplate('generic-active-host');
        $groupId = $this->createHostGroup('group');
        $host = new Host(
            id: new HostId($templateId),
            name: new HostName('generic-active-host'),
            alias: null,
            address: new HostAddress('127.0.0.1'),
            activated: true,
            pollerId: new PollerId($pollerId),
            templateIds: new Collection([], HostTemplateId::class),
            hostGroupIds: new Collection([new HostGroupId($groupId)], HostGroupId::class),
        );

        $this->repository->replaceRelations($host);

        self::assertSame([], $this->intColumn('SELECT hostgroup_hg_id FROM hostgroup_relation WHERE host_host_id = ?', $templateId));
    }

    public function testFindAncestorIdsLeavesTheExcludedHostOutOfTheTraversal(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('edited', $pollerId);
        $childId = $this->createHost('child', $pollerId);
        $this->linkHostToParent($childId, $hostId);

        $withEdge = array_map(static fn (HostId $id): int => $id->value, $this->repository->findAncestorIds(new Collection([new HostId($childId)], HostId::class))->toArray());
        $withoutEdge = array_map(static fn (HostId $id): int => $id->value, $this->repository->findAncestorIds(new Collection([new HostId($childId)], HostId::class), new HostId($hostId))->toArray());

        sort($withEdge);
        self::assertSame([$hostId, $childId], $withEdge);
        self::assertSame([$childId], $withoutEdge);
    }

    public function testFindAncestorIdsReturnsNothingForAnEmptyInput(): void
    {
        self::assertCount(0, $this->repository->findAncestorIds(new Collection([], HostId::class)));
    }

    public function testItReadsTemplatesInInheritanceOrderRatherThanById(): void
    {
        $pollerId = $this->createPoller('Central');
        $firstTemplateId = $this->createHostTemplate('generic-active-host');
        $secondTemplateId = $this->createHostTemplate('generic-passive-host');
        $hostId = $this->createHost('server-01', $pollerId);
        // Inherits from the higher id first, so an id-ordered read would give the wrong answer.
        $this->linkHostToTemplate($hostId, $secondTemplateId, order: 0);
        $this->linkHostToTemplate($hostId, $firstTemplateId, order: 1);

        $hosts = iterator_to_array($this->repository->findAll(HostCriteria::unscoped()));

        self::assertSame(
            [$secondTemplateId, $firstTemplateId],
            array_map(static fn (HostTemplateId $id): int => $id->value, $hosts[0]->templateIds->toArray()),
        );
    }

    public function testFindOneReturnsNullForANonExistentId(): void
    {
        self::assertNull($this->repository->findOne(new HostId(999999), TestActingUsers::unrestricted()));
    }

    public function testFindOneReturnsNullForAHostTemplate(): void
    {
        $templateId = $this->createHostTemplate('a-template');

        self::assertNull($this->repository->findOne(new HostId($templateId), TestActingUsers::unrestricted()));
    }

    public function testFindOneReturnsTheHostWithItsBaseFields(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-01', $pollerId, alias: 'srv01', address: '10.0.0.1');

        $host = $this->repository->findOne(new HostId($hostId), TestActingUsers::unrestricted());

        self::assertNotNull($host);
        self::assertSame($hostId, $host->id()->value);
        self::assertSame('server-01', $host->name->value);
        self::assertSame('srv01', $host->alias?->value);
        self::assertSame($pollerId, $host->pollerId->value);
    }

    public function testFindOneHydratesTheSnmpCommunity(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-snmp', $pollerId);
        $this->connection->update('host', ['host_snmp_community' => 'public'], ['host_id' => $hostId]);

        $host = $this->repository->findOne(new HostId($hostId), TestActingUsers::unrestricted());

        self::assertNotNull($host);
        self::assertSame('public', $host->snmpCommunity?->value);
    }

    /**
     * `sethostparam "host;snmp_community;"` (CLAPI) writes '', not NULL — no coercion in the
     * setparam path. A host cleared this way must read back as "no SNMP community", not crash.
     */
    public function testFindOneTreatsAnEmptySnmpCommunityAndVersionAsUnset(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-empty-snmp', $pollerId);
        $this->connection->update(
            'host',
            ['host_snmp_community' => '', 'host_snmp_version' => ''],
            ['host_id' => $hostId],
        );

        $host = $this->repository->findOne(new HostId($hostId), TestActingUsers::unrestricted());

        self::assertNotNull($host);
        self::assertNull($host->snmpCommunity);
        self::assertNull($host->snmpVersion);
    }

    /**
     * Same CLAPI gap as SNMP: `sethostparam "host;notes;"` and siblings write '', not NULL, for
     * every Extended Informations field, including geo_coords.
     */
    public function testFindOneTreatsEmptyExtendedInformationsColumnsAsUnset(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-empty-extended', $pollerId);
        $this->connection->update(
            'host',
            ['host_comment' => '', 'geo_coords' => ''],
            ['host_id' => $hostId],
        );
        $this->connection->update(
            'extended_host_information',
            ['ehi_notes_url' => '', 'ehi_notes' => '', 'ehi_action_url' => '', 'ehi_icon_image_alt' => ''],
            ['host_host_id' => $hostId],
        );

        $host = $this->repository->findOne(new HostId($hostId), TestActingUsers::unrestricted());

        self::assertNotNull($host);
        self::assertNull($host->extendedInformations?->noteUrl);
        self::assertNull($host->extendedInformations?->note);
        self::assertNull($host->extendedInformations?->actionUrl);
        self::assertNull($host->extendedInformations?->altIcon);
        self::assertNull($host->extendedInformations?->comment);
        self::assertNull($host->extendedInformations?->geoCoordinates);
    }

    public function testFindOneHydratesTheHostMacros(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-macros', $pollerId);
        $this->insertHostMacro($hostId, '$_HOSTCOMMUNITY$', 'public', isPassword: false, order: 0);
        $this->insertHostMacro($hostId, '$_HOSTTOKEN$', 's3cr3t', isPassword: true, order: 1);

        $host = $this->repository->findOne(new HostId($hostId), TestActingUsers::unrestricted());

        self::assertNotNull($host);
        self::assertCount(2, $host->checkOptions->macros);
        self::assertSame('COMMUNITY', $host->checkOptions->macros[0]->name->value);
        self::assertSame('public', $host->checkOptions->macros[0]->value);
        self::assertFalse($host->checkOptions->macros[0]->isPassword);
        self::assertSame('TOKEN', $host->checkOptions->macros[1]->name->value);
        self::assertTrue($host->checkOptions->macros[1]->isPassword);

        /** @var list<int|string> $ids */
        $ids = $this->connection->fetchFirstColumn(
            'SELECT host_macro_id FROM on_demand_macro_host WHERE host_host_id = ? ORDER BY host_macro_id',
            [$hostId],
        );
        self::assertSame((int) $ids[0], $host->checkOptions->macros[0]->id?->value);
        self::assertSame((int) $ids[1], $host->checkOptions->macros[1]->id?->value);
        self::assertTrue($host->checkOptions->macros[0]->isDirect());
    }

    public function testFindOneReturnsNullWhenTheActorHasNoAccess(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('restricted-host', $pollerId);
        $actorId = new UserId(43);
        $this->accessGroupRepository->groupIdsByUserId[$actorId->value] = [501];
        // Deliberately not linked to any centreon_acl row for this group.

        self::assertNull($this->repository->findOne(new HostId($hostId), TestActingUsers::restricted($actorId->value)));
    }

    public function testFindOneReturnsTheHostWhenTheActorHasAccess(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('accessible-host', $pollerId);
        $actorId = new UserId(44);
        $groupId = 502;
        $this->accessGroupRepository->groupIdsByUserId[$actorId->value] = [$groupId];
        $this->linkHostToAcl($hostId, $groupId);

        $host = $this->repository->findOne(new HostId($hostId), TestActingUsers::restricted($actorId->value));

        self::assertNotNull($host);
        self::assertSame($hostId, $host->id()->value);
    }

    public function testFindStateGivesTheActivationAndThePollerOfAHost(): void
    {
        $pollerId = $this->createPoller('Central');
        $enabledHostId = $this->createHost('enabled-host', $pollerId);
        $disabledHostId = $this->createHost('disabled-host', $pollerId, activated: false);

        self::assertEquals(new HostState(true, new PollerId($pollerId)), $this->repository->findState(new HostId($enabledHostId), TestActingUsers::unrestricted()));
        self::assertEquals(new HostState(false, new PollerId($pollerId)), $this->repository->findState(new HostId($disabledHostId), TestActingUsers::unrestricted()));
    }

    public function testFindStateGivesNoPollerToAHostWithoutOne(): void
    {
        $this->connection->insert('host', ['host_name' => 'no-poller', 'host_address' => '127.0.0.1', 'host_activate' => '1', 'host_register' => '1']);
        $hostId = (int) $this->connection->lastInsertId();

        self::assertEquals(new HostState(true, null), $this->repository->findState(new HostId($hostId), TestActingUsers::unrestricted()));
    }

    /**
     * Stored data the host form refuses (a too-long legacy note, invalid coordinates) breaks findOne(), not this.
     */
    public function testFindStateReadsAHostWhoseOtherDataTheHostFormWouldRefuse(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('legacy-host', $pollerId);
        $this->connection->update('host', ['geo_coords' => 'not-coordinates'], ['host_id' => $hostId]);
        $this->connection->update('extended_host_information', ['ehi_notes' => str_repeat('n', 600)], ['host_host_id' => $hostId]);

        self::assertEquals(new HostState(true, new PollerId($pollerId)), $this->repository->findState(new HostId($hostId), TestActingUsers::unrestricted()));
        $this->expectException(\InvalidArgumentException::class);
        $this->repository->findOne(new HostId($hostId), TestActingUsers::unrestricted());
    }

    public function testFindStateFindsNeitherAHostTemplateNorAnUnknownHost(): void
    {
        $templateId = $this->createHostTemplate('a-template');

        self::assertNull($this->repository->findState(new HostId($templateId), TestActingUsers::unrestricted()));
        self::assertNull($this->repository->findState(new HostId(999999), TestActingUsers::unrestricted()));
    }

    public function testFindStateFindsOnlyAHostInTheScopeOfARestrictedActor(): void
    {
        $pollerId = $this->createPoller('Central');
        $accessibleHostId = $this->createHost('accessible-host', $pollerId);
        $hiddenHostId = $this->createHost('hidden-host', $pollerId);
        $actorId = 45;
        $this->accessGroupRepository->groupIdsByUserId[$actorId] = [503];
        $this->linkHostToAcl($accessibleHostId, 503);

        self::assertEquals(new HostState(true, new PollerId($pollerId)), $this->repository->findState(new HostId($accessibleHostId), TestActingUsers::restricted($actorId)));
        self::assertNull($this->repository->findState(new HostId($hiddenHostId), TestActingUsers::restricted($actorId)));
    }

    public function testRemoveDeletesTheHostRow(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('to-be-deleted', $pollerId);
        $host = $this->repository->findOne(new HostId($hostId), TestActingUsers::unrestricted());
        self::assertNotNull($host);

        $this->repository->remove($host);

        /** @var int|string $remainingCount */
        $remainingCount = $this->connection->fetchOne(
            'SELECT COUNT(*) FROM host WHERE host_id = ?',
            [$hostId],
        );
        self::assertSame(0, (int) $remainingCount);
    }

    public function testRemoveDeletesADependencyWhoseLastParentHostIsRemoved(): void
    {
        $pollerId = $this->createPoller('Central');
        $parentId = $this->createHost('parent', $pollerId);
        $childId = $this->createHost('child', $pollerId);
        $dependencyId = $this->createDependency();
        $this->connection->insert('dependency_hostParent_relation', ['dependency_dep_id' => $dependencyId, 'host_host_id' => $parentId]);
        $this->connection->insert('dependency_hostChild_relation', ['dependency_dep_id' => $dependencyId, 'host_host_id' => $childId]);

        $this->repository->remove($this->findHost($parentId));

        self::assertFalse($this->dependencyExists($dependencyId));
    }

    public function testRemoveDeletesADependencyWhoseLastChildHostIsRemoved(): void
    {
        $pollerId = $this->createPoller('Central');
        $parentId = $this->createHost('parent', $pollerId);
        $childId = $this->createHost('child', $pollerId);
        $dependencyId = $this->createDependency();
        $this->connection->insert('dependency_hostParent_relation', ['dependency_dep_id' => $dependencyId, 'host_host_id' => $parentId]);
        $this->connection->insert('dependency_hostChild_relation', ['dependency_dep_id' => $dependencyId, 'host_host_id' => $childId]);

        $this->repository->remove($this->findHost($childId));

        self::assertFalse($this->dependencyExists($dependencyId));
    }

    public function testRemoveKeepsADependencyThatStillHasAnotherParentHost(): void
    {
        $pollerId = $this->createPoller('Central');
        $parentId = $this->createHost('parent', $pollerId);
        $otherParentId = $this->createHost('other-parent', $pollerId);
        $dependencyId = $this->createDependency();
        $this->connection->insert('dependency_hostParent_relation', ['dependency_dep_id' => $dependencyId, 'host_host_id' => $parentId]);
        $this->connection->insert('dependency_hostParent_relation', ['dependency_dep_id' => $dependencyId, 'host_host_id' => $otherParentId]);

        $this->repository->remove($this->findHost($parentId));

        self::assertTrue($this->dependencyExists($dependencyId));
    }

    public function testRemoveLeavesUnrelatedDependenciesUntouched(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-01', $pollerId);
        $unrelatedDependencyId = $this->createDependency();

        $this->repository->remove($this->findHost($hostId));

        self::assertTrue($this->dependencyExists($unrelatedDependencyId));
    }

    public function testFindOneRoundTripsExtendedInformationsAndSnmp(): void
    {
        $pollerId = $this->createPoller('Central');
        $timezoneId = $this->createTimezone('Europe/Paris');
        $imgId = $this->createImage('server.png');

        $host = new Host(
            id: null,
            name: new HostName('server-full'),
            alias: new HostAlias('srv-full'),
            address: new HostAddress('10.0.0.9'),
            activated: true,
            pollerId: new PollerId($pollerId),
            templateIds: new Collection([], HostTemplateId::class),
            hostGroupIds: new Collection([], HostGroupId::class),
            snmpVersion: SnmpVersionEnum::TwoC,
            snmpCommunity: new SnmpCommunity('public'),
            timezoneId: new TimezoneId($timezoneId),
            extendedInformations: new ExtendedInformations(
                noteUrl: 'https://example.com/notes',
                note: 'a free-text note',
                actionUrl: 'https://example.com/actions',
                iconId: new MediaId($imgId),
                altIcon: 'server icon',
                comment: 'internal comment',
                geoCoordinates: GeoCoordinates::fromString('48.8566,2.3522'),
            ),
        );
        $this->repository->add($host);

        $found = $this->repository->findOne(new HostId($host->id()->value), TestActingUsers::unrestricted());

        self::assertNotNull($found);
        self::assertNotNull($found->extendedInformations);
        self::assertNotNull($found->extendedInformations->geoCoordinates);
        self::assertSame(SnmpVersionEnum::TwoC, $found->snmpVersion);
        self::assertSame('public', $found->snmpCommunity?->value);
        self::assertSame($timezoneId, $found->timezoneId?->value);
        self::assertSame('https://example.com/notes', $found->extendedInformations->noteUrl);
        self::assertSame('a free-text note', $found->extendedInformations->note);
        self::assertSame('https://example.com/actions', $found->extendedInformations->actionUrl);
        self::assertSame($imgId, $found->extendedInformations->iconId?->value);
        self::assertSame('server icon', $found->extendedInformations->altIcon);
        self::assertSame('internal comment', $found->extendedInformations->comment);
        self::assertSame('48.8566', $found->extendedInformations->geoCoordinates->latitude);
        self::assertSame('2.3522', $found->extendedInformations->geoCoordinates->longitude);
    }

    public function testFindOneRoundTripsSchedulingOptionsAndDataProcessing(): void
    {
        $pollerId = $this->createPoller('Central');
        $timePeriodId = $this->createTimePeriod('24x7');
        $eventHandlerCommandId = $this->createCheckCommand('event-handler');

        $host = new Host(
            id: null,
            name: new HostName('server-scheduling-full'),
            alias: null,
            address: new HostAddress('10.0.0.10'),
            activated: true,
            pollerId: new PollerId($pollerId),
            templateIds: new Collection([], HostTemplateId::class),
            hostGroupIds: new Collection([], HostGroupId::class),
            schedulingOptions: new SchedulingOptions(
                checkTimeperiodId: new TimePeriodId($timePeriodId),
                maxCheckAttempts: 3,
                normalCheckInterval: 5,
                retryCheckInterval: 1,
                activeCheckEnabled: TriStateEnum::True,
                passiveCheckEnabled: TriStateEnum::False,
            ),
            dataProcessing: new DataProcessing(
                checkFreshness: TriStateEnum::True,
                flapDetectionEnabled: TriStateEnum::False,
                eventHandlerEnabled: TriStateEnum::UseDefault,
                acknowledgmentTimeout: 15,
                freshnessThreshold: 120,
                lowFlapThreshold: 10,
                highFlapThreshold: 60,
                eventHandlerCommandId: new CommandId($eventHandlerCommandId),
                eventHandlerArgs: ['warn', "line1\nline2\tcol\rret"],
            ),
        );
        $this->repository->add($host);

        $found = $this->repository->findOne(new HostId($host->id()->value), TestActingUsers::unrestricted());

        self::assertNotNull($found);
        self::assertSame($timePeriodId, $found->schedulingOptions->checkTimeperiodId?->value);
        self::assertSame(3, $found->schedulingOptions->maxCheckAttempts);
        self::assertSame(5, $found->schedulingOptions->normalCheckInterval);
        self::assertSame(1, $found->schedulingOptions->retryCheckInterval);
        self::assertSame(TriStateEnum::True, $found->schedulingOptions->activeCheckEnabled);
        self::assertSame(TriStateEnum::False, $found->schedulingOptions->passiveCheckEnabled);
        self::assertSame(TriStateEnum::True, $found->dataProcessing->checkFreshness);
        self::assertSame(TriStateEnum::False, $found->dataProcessing->flapDetectionEnabled);
        self::assertSame(TriStateEnum::UseDefault, $found->dataProcessing->eventHandlerEnabled);
        self::assertSame(15, $found->dataProcessing->acknowledgmentTimeout);
        self::assertSame(120, $found->dataProcessing->freshnessThreshold);
        self::assertSame(10, $found->dataProcessing->lowFlapThreshold);
        self::assertSame(60, $found->dataProcessing->highFlapThreshold);
        self::assertSame($eventHandlerCommandId, $found->dataProcessing->eventHandlerCommandId?->value);
        self::assertSame(['warn', "line1\nline2\tcol\rret"], $found->dataProcessing->eventHandlerArgs);
    }

    public function testFindOneDefaultsTriStateColumnsToUseDefaultWhenUnset(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-defaults', $pollerId);

        $found = $this->repository->findOne(new HostId($hostId), TestActingUsers::unrestricted());

        self::assertNotNull($found);
        self::assertSame(TriStateEnum::UseDefault, $found->schedulingOptions->activeCheckEnabled);
        self::assertSame(TriStateEnum::UseDefault, $found->schedulingOptions->passiveCheckEnabled);
        self::assertNull($found->schedulingOptions->checkTimeperiodId);
        self::assertNull($found->schedulingOptions->maxCheckAttempts);
        self::assertSame([], $found->dataProcessing->eventHandlerArgs);
        self::assertSame([], $found->checkOptions->args);
    }

    public function testFindOneRoundTripsTheCheckCommandAndItsArguments(): void
    {
        $pollerId = $this->createPoller('Central');
        $commandId = $this->createCheckCommand('check_ping');

        $host = new Host(
            id: null,
            name: new HostName('server-checkopts'),
            alias: null,
            address: new HostAddress('10.0.0.11'),
            activated: true,
            pollerId: new PollerId($pollerId),
            templateIds: new Collection([], HostTemplateId::class),
            hostGroupIds: new Collection([], HostGroupId::class),
            checkOptions: new CheckOptions(new CommandId($commandId), ['-H 10.0.0.11', "line1\nline2\tcol\rret"]),
        );
        $this->repository->add($host);

        $found = $this->repository->findOne(new HostId($host->id()->value), TestActingUsers::unrestricted());

        self::assertNotNull($found);
        self::assertSame($commandId, $found->checkOptions->checkCommandId?->value);
        self::assertSame(['-H 10.0.0.11', "line1\nline2\tcol\rret"], $found->checkOptions->args);
    }

    public function testFindOneHydratesCategoriesAndSeverity(): void
    {
        $pollerId = $this->createPoller('Central');
        $categoryId = $this->createHostCategory('Production');
        $severityId = $this->createHostSeverity('Critical', level: 1);

        $host = new Host(
            id: null,
            name: new HostName('server-categorised-findone'),
            alias: null,
            address: new HostAddress('10.0.0.12'),
            activated: true,
            pollerId: new PollerId($pollerId),
            templateIds: new Collection([], HostTemplateId::class),
            hostGroupIds: new Collection([], HostGroupId::class),
            categoryIds: new Collection([new HostCategoryId($categoryId)], HostCategoryId::class),
            severityId: new HostSeverityId($severityId),
        );
        $this->repository->add($host);

        $found = $this->repository->findOne(new HostId($host->id()->value), TestActingUsers::unrestricted());

        self::assertNotNull($found);
        self::assertSame(
            [$categoryId],
            array_map(static fn (HostCategoryId $id): int => $id->value, $found->categoryIds->toArray()),
        );
        self::assertSame($severityId, $found->severityId?->value);
    }

    public function testFindOneHydratesParentAndChildHostIds(): void
    {
        $pollerId = $this->createPoller('Central');
        $parentId = $this->createHost('router-findone', $pollerId);
        $childId = $this->createHost('vm-findone', $pollerId);

        $host = new Host(
            id: null,
            name: new HostName('server-linked-findone'),
            alias: null,
            address: new HostAddress('10.0.0.13'),
            activated: true,
            pollerId: new PollerId($pollerId),
            templateIds: new Collection([], HostTemplateId::class),
            hostGroupIds: new Collection([], HostGroupId::class),
            parentHostIds: new Collection([new HostId($parentId)], HostId::class),
            childHostIds: new Collection([new HostId($childId)], HostId::class),
        );
        $this->repository->add($host);

        $found = $this->repository->findOne(new HostId($host->id()->value), TestActingUsers::unrestricted());

        self::assertNotNull($found);
        self::assertSame(
            [$parentId],
            array_map(static fn (HostId $id): int => $id->value, $found->parentHostIds->toArray()),
        );
        self::assertSame(
            [$childId],
            array_map(static fn (HostId $id): int => $id->value, $found->childHostIds->toArray()),
        );
    }

    public function testAddPersistsNotifications(): void
    {
        $pollerId = $this->createPoller('Central');
        $contactId = $this->createContact('notified-contact');
        $contactGroupId = $this->createContactGroup('notified-group');
        $periodId = $this->createTimePeriod('24x7');

        $host = $this->hostWithNotifications($pollerId, new Notifications(
            enabled: TriStateEnum::True,
            contactIds: new Collection([new NotificationContactId($contactId)], NotificationContactId::class),
            contactGroupIds: new Collection([new ContactGroupId($contactGroupId)], ContactGroupId::class),
            options: [NotificationOptionEnum::Down, NotificationOptionEnum::Recovery],
            interval: 30,
            periodId: new TimePeriodId($periodId),
            firstDelay: 10,
            recoveryDelay: 20,
            contactAdditiveInheritance: true,
            contactGroupAdditiveInheritance: true,
        ));

        $this->repository->add($host);

        /** @var array{host_notifications_enabled: string, host_notification_options: string|null,
         *      host_notification_interval: numeric-string|null, timeperiod_tp_id2: numeric-string|null,
         *      host_first_notification_delay: numeric-string|null, host_recovery_notification_delay: numeric-string|null,
         *      contact_additive_inheritance: numeric-string|null, cg_additive_inheritance: numeric-string|null}|false $row */
        $row = $this->connection->fetchAssociative(
            'SELECT host_notifications_enabled, host_notification_options, host_notification_interval,
                    timeperiod_tp_id2, host_first_notification_delay, host_recovery_notification_delay,
                    contact_additive_inheritance, cg_additive_inheritance
             FROM host WHERE host_id = ?',
            [$host->id()->value],
        );
        self::assertIsArray($row);
        self::assertSame('1', $row['host_notifications_enabled']);
        self::assertSame('d,r', $row['host_notification_options']);
        self::assertSame(30, (int) $row['host_notification_interval']);
        self::assertSame($periodId, (int) $row['timeperiod_tp_id2']);
        self::assertSame(10, (int) $row['host_first_notification_delay']);
        self::assertSame(20, (int) $row['host_recovery_notification_delay']);
        self::assertSame(1, (int) $row['contact_additive_inheritance']);
        self::assertSame(1, (int) $row['cg_additive_inheritance']);

        self::assertSame(
            [$contactId],
            $this->linkedIds('SELECT contact_id AS id FROM contact_host_relation WHERE host_host_id = ?', $host->id()->value),
        );
        self::assertSame(
            [$contactGroupId],
            $this->linkedIds('SELECT contactgroup_cg_id AS id FROM contactgroup_host_relation WHERE host_host_id = ?', $host->id()->value),
        );
    }

    /**
     * Legacy writes the Default tri-state and NULL everywhere else for a payload carrying no
     * notification field, and the engine then resolves the directive through the template chain.
     * Writing '0' instead would silently turn notifications off on every such host.
     */
    public function testAddPersistsTheDefaultTriStateWithoutANotificationsBlock(): void
    {
        $pollerId = $this->createPoller('Central');

        $host = $this->hostWithNotifications($pollerId, null);

        $this->repository->add($host);

        /** @var array{host_notifications_enabled: string, host_notification_options: string|null,
         *      host_notification_interval: numeric-string|null, timeperiod_tp_id2: numeric-string|null,
         *      host_first_notification_delay: numeric-string|null, host_recovery_notification_delay: numeric-string|null,
         *      contact_additive_inheritance: numeric-string|null, cg_additive_inheritance: numeric-string|null}|false $row */
        $row = $this->connection->fetchAssociative(
            'SELECT host_notifications_enabled, host_notification_options, host_notification_interval,
                    timeperiod_tp_id2, host_first_notification_delay, host_recovery_notification_delay,
                    contact_additive_inheritance, cg_additive_inheritance
             FROM host WHERE host_id = ?',
            [$host->id()->value],
        );
        self::assertIsArray($row);
        self::assertSame('2', $row['host_notifications_enabled']);
        self::assertNull($row['host_notification_options']);
        self::assertNull($row['host_notification_interval']);
        self::assertNull($row['timeperiod_tp_id2']);
        self::assertNull($row['host_first_notification_delay']);
        self::assertNull($row['host_recovery_notification_delay']);
        self::assertSame(0, (int) $row['contact_additive_inheritance']);
        self::assertSame(0, (int) $row['cg_additive_inheritance']);
    }

    public function testAddWritesNoNotificationOptionForAnEmptyList(): void
    {
        $pollerId = $this->createPoller('Central');

        $host = $this->hostWithNotifications($pollerId, new Notifications(
            enabled: TriStateEnum::False,
            contactIds: new Collection([], NotificationContactId::class),
            contactGroupIds: new Collection([], ContactGroupId::class),
        ));

        $this->repository->add($host);

        /** @var array{host_notifications_enabled: string, host_notification_options: string|null}|false $row */
        $row = $this->connection->fetchAssociative(
            'SELECT host_notifications_enabled, host_notification_options FROM host WHERE host_id = ?',
            [$host->id()->value],
        );
        self::assertIsArray($row);
        self::assertSame('0', $row['host_notifications_enabled']);
        // NULL, not an empty string: legacy leaves the column unset so the engine inherits it
        self::assertNull($row['host_notification_options']);
    }

    /**
     * Covers every letter of the engine's `host_notification_options` format in one go: a missing
     * or wrong mapping silently changes when the engine notifies, and nothing else would catch it.
     */
    public function testAddMapsEveryNotificationOptionToItsEngineLetter(): void
    {
        $pollerId = $this->createPoller('Central');

        $host = $this->hostWithNotifications($pollerId, new Notifications(
            enabled: TriStateEnum::True,
            contactIds: new Collection([], NotificationContactId::class),
            contactGroupIds: new Collection([], ContactGroupId::class),
            options: [
                NotificationOptionEnum::Down,
                NotificationOptionEnum::Unreachable,
                NotificationOptionEnum::Recovery,
                NotificationOptionEnum::Flapping,
                NotificationOptionEnum::DowntimeScheduled,
            ],
        ));

        $this->repository->add($host);

        self::assertSame(
            'd,u,r,f,s',
            $this->connection->fetchOne('SELECT host_notification_options FROM host WHERE host_id = ?', [$host->id()->value]),
        );
    }

    public function testAddPersistsTheNoneNotificationOption(): void
    {
        $pollerId = $this->createPoller('Central');

        $host = $this->hostWithNotifications($pollerId, new Notifications(
            enabled: TriStateEnum::UseDefault,
            contactIds: new Collection([], NotificationContactId::class),
            contactGroupIds: new Collection([], ContactGroupId::class),
            options: [NotificationOptionEnum::None],
        ));

        $this->repository->add($host);

        // "none" is a real stored value ('n'), distinct from "no option set" (NULL): it tells the
        // engine to notify on nothing rather than to inherit the option from the template chain
        self::assertSame(
            'n',
            $this->connection->fetchOne('SELECT host_notification_options FROM host WHERE host_id = ?', [$host->id()->value]),
        );
    }

    public function testFindMacrosReturnsTheHostOwnMacrosWithTheirIds(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-find-macros', $pollerId);
        $otherHostId = $this->createHost('server-other', $pollerId);
        $this->insertHostMacro($hostId, '$_HOSTCOMMUNITY$', 'public', isPassword: false, order: 0);
        $this->insertHostMacro($hostId, '$_HOSTTOKEN$', 's3cr3t', isPassword: true, order: 1);
        $this->insertHostMacro($otherHostId, '$_HOSTELSEWHERE$', 'x', isPassword: false, order: 0);

        $macros = array_values($this->repository->findMacros(new HostId($hostId))->toArray());

        /** @var list<int|string> $ids */
        $ids = $this->connection->fetchFirstColumn(
            'SELECT host_macro_id FROM on_demand_macro_host WHERE host_host_id = ? ORDER BY host_macro_id',
            [$hostId],
        );
        self::assertSame(['COMMUNITY', 'TOKEN'], array_map(static fn (HostMacro $macro): string => $macro->name->value, $macros));
        self::assertSame(array_map('intval', $ids), array_map(static fn (HostMacro $macro): ?int => $macro->id?->value, $macros));
        self::assertTrue($macros[1]->isPassword);
        self::assertTrue($macros[0]->isDirect());
    }

    public function testFindMacrosReturnsNothingForAHostWithoutMacros(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-no-macros', $pollerId);

        self::assertCount(0, $this->repository->findMacros(new HostId($hostId)));
    }

    public function testFindOneRoundTripsNotifications(): void
    {
        $pollerId = $this->createPoller('Central');
        $contactId = $this->createContact('notified-contact');
        $contactGroupId = $this->createContactGroup('notified-group');
        $periodId = $this->createTimePeriod('24x7');

        $host = $this->hostWithNotifications($pollerId, new Notifications(
            enabled: TriStateEnum::True,
            contactIds: new Collection([new NotificationContactId($contactId)], NotificationContactId::class),
            contactGroupIds: new Collection([new ContactGroupId($contactGroupId)], ContactGroupId::class),
            options: [NotificationOptionEnum::Down, NotificationOptionEnum::Recovery],
            interval: 30,
            periodId: new TimePeriodId($periodId),
            firstDelay: 10,
            recoveryDelay: 20,
            contactAdditiveInheritance: true,
            contactGroupAdditiveInheritance: true,
        ));
        $this->repository->add($host);

        $found = $this->repository->findOne(new HostId($host->id()->value), TestActingUsers::unrestricted());

        self::assertNotNull($found);
        self::assertNotNull($found->notifications);
        self::assertSame(TriStateEnum::True, $found->notifications->enabled);
        self::assertSame(
            [$contactId],
            array_map(static fn (NotificationContactId $id): int => $id->value, $found->notifications->contactIds->toArray()),
        );
        self::assertSame(
            [$contactGroupId],
            array_map(static fn (ContactGroupId $id): int => $id->value, $found->notifications->contactGroupIds->toArray()),
        );
        self::assertSame(
            [NotificationOptionEnum::Down, NotificationOptionEnum::Recovery],
            $found->notifications->options,
        );
        self::assertSame(30, $found->notifications->interval);
        self::assertSame($periodId, $found->notifications->periodId?->value);
        self::assertSame(10, $found->notifications->firstDelay);
        self::assertSame(20, $found->notifications->recoveryDelay);
        self::assertTrue($found->notifications->contactAdditiveInheritance);
        self::assertTrue($found->notifications->contactGroupAdditiveInheritance);
    }

    /**
     * A host carrying no notification field persists the Default tri-state and NULL everywhere else
     * (see {@see self::testAddPersistsTheDefaultTriStateWithoutANotificationsBlock()}); findOne must
     * read that back as the same neutral block, never as "notifications off".
     */
    public function testFindOneReadsBackTheDefaultNotificationsBlock(): void
    {
        $pollerId = $this->createPoller('Central');
        $host = $this->hostWithNotifications($pollerId, null);
        $this->repository->add($host);

        $found = $this->repository->findOne(new HostId($host->id()->value), TestActingUsers::unrestricted());

        self::assertNotNull($found);
        self::assertNotNull($found->notifications);
        self::assertSame(TriStateEnum::UseDefault, $found->notifications->enabled);
        self::assertSame([], $found->notifications->contactIds->toArray());
        self::assertSame([], $found->notifications->contactGroupIds->toArray());
        self::assertSame([], $found->notifications->options);
        self::assertNull($found->notifications->interval);
        self::assertNull($found->notifications->periodId);
        self::assertNull($found->notifications->firstDelay);
        self::assertNull($found->notifications->recoveryDelay);
        self::assertFalse($found->notifications->contactAdditiveInheritance);
        self::assertFalse($found->notifications->contactGroupAdditiveInheritance);
    }

    public function testReplaceRelationsAndMacrosReplacesGroupsTemplatesCategoriesAndSeverity(): void
    {
        $pollerId = $this->createPoller('Central');
        $oldGroup = $this->createHostGroup('group-old');
        $newGroup = $this->createHostGroup('group-new');
        $oldTemplate = $this->createHostTemplate('template-old');
        $newTemplate = $this->createHostTemplate('template-new');
        $oldCategory = $this->createHostCategory('category-old');
        $newCategory = $this->createHostCategory('category-new');
        $oldSeverity = $this->createHostSeverity('severity-old', level: 1);
        $newSeverity = $this->createHostSeverity('severity-new', level: 2);

        $host = $this->host(
            name: 'server-01',
            pollerId: $pollerId,
            hostGroupIds: [$oldGroup],
            templateIds: [$oldTemplate],
            categoryIds: [$oldCategory],
            severityId: $oldSeverity,
        );
        $this->repository->add($host);
        $hostId = $host->id()->value;

        $this->repository->replaceRelationsAndMacros($this->host(
            id: $hostId,
            name: 'server-01',
            pollerId: $pollerId,
            hostGroupIds: [$newGroup],
            templateIds: [$newTemplate],
            categoryIds: [$newCategory],
            severityId: $newSeverity,
        ));

        self::assertSame(
            [$newGroup],
            $this->intColumn('SELECT hostgroup_hg_id FROM hostgroup_relation WHERE host_host_id = ?', $hostId),
        );
        self::assertSame(
            [$newTemplate],
            $this->intColumn('SELECT host_tpl_id FROM host_template_relation WHERE host_host_id = ?', $hostId),
        );
        self::assertEqualsCanonicalizing(
            [$newCategory, $newSeverity],
            $this->intColumn('SELECT hostcategories_hc_id FROM hostcategories_relation WHERE host_host_id = ?', $hostId),
        );
    }

    public function testReplaceRelationsAndMacrosReplacesParentAndChildRelations(): void
    {
        $pollerId = $this->createPoller('Central');
        $oldParent = $this->createHost('old-parent', $pollerId);
        $newParent = $this->createHost('new-parent', $pollerId);
        $oldChild = $this->createHost('old-child', $pollerId);
        $newChild = $this->createHost('new-child', $pollerId);

        $host = $this->host(name: 'server-01', pollerId: $pollerId, parentHostIds: [$oldParent], childHostIds: [$oldChild]);
        $this->repository->add($host);
        $hostId = $host->id()->value;

        $this->repository->replaceRelationsAndMacros($this->host(
            id: $hostId,
            name: 'server-01',
            pollerId: $pollerId,
            parentHostIds: [$newParent],
            childHostIds: [$newChild],
        ));

        self::assertSame(
            [$newParent],
            $this->intColumn('SELECT host_parent_hp_id FROM host_hostparent_relation WHERE host_host_id = ?', $hostId),
        );
        self::assertSame(
            [$newChild],
            $this->intColumn('SELECT host_host_id FROM host_hostparent_relation WHERE host_parent_hp_id = ?', $hostId),
        );
    }

    public function testReplaceRelationsAndMacrosWritesMacrosInPlace(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-01', $pollerId);
        $this->connection->insert('on_demand_macro_host', [
            'host_macro_name' => '$_HOSTRENAMED$',
            'host_macro_value' => 'old-value',
            // Written by the legacy form, which this layer neither reads nor writes.
            'description' => 'set by legacy',
            'host_host_id' => $hostId,
        ]);
        $keptId = (int) $this->connection->lastInsertId();
        $this->connection->insert('on_demand_macro_host', [
            'host_macro_name' => '$_HOSTDROPPED$',
            'host_macro_value' => 'x',
            'host_host_id' => $hostId,
        ]);

        $this->repository->replaceRelationsAndMacros($this->host(
            id: $hostId,
            name: 'server-01',
            pollerId: $pollerId,
            macros: [
                new HostMacro(new HostMacroName('new_name'), 'new-value', isPassword: true, id: new HostMacroId($keptId)),
                new HostMacro(new HostMacroName('added'), 'added-value', isPassword: false),
            ],
        ));

        $rows = $this->macroRows($hostId);
        self::assertCount(2, $rows);
        // Updated under its id, its legacy description untouched.
        self::assertSame(
            ['host_macro_id' => $keptId, 'host_macro_name' => '$_HOSTNEW_NAME$', 'host_macro_value' => 'new-value', 'is_password' => 1, 'description' => 'set by legacy'],
            $rows[0],
        );
        // A macro without id is inserted; the one no longer listed is deleted.
        self::assertSame('$_HOSTADDED$', $rows[1]['host_macro_name']);
        self::assertNull($rows[1]['is_password']);
    }

    public function testReplaceMacrosWritesMacrosInPlaceAndLeavesTheRelationsAlone(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('server-01', $pollerId);
        $groupId = $this->createHostGroup('linux');
        $this->connection->insert('hostgroup_relation', ['hostgroup_hg_id' => $groupId, 'host_host_id' => $hostId]);
        $this->connection->insert('on_demand_macro_host', [
            'host_macro_name' => '$_HOSTKEPT$',
            'host_macro_value' => 'old-value',
            'description' => 'set by legacy',
            'host_host_id' => $hostId,
        ]);
        $keptId = (int) $this->connection->lastInsertId();
        $this->connection->insert('on_demand_macro_host', [
            'host_macro_name' => '$_HOSTDROPPED$',
            'host_macro_value' => 'x',
            'host_host_id' => $hostId,
        ]);

        $this->repository->replaceMacros($this->host(
            id: $hostId,
            name: 'server-01',
            pollerId: $pollerId,
            macros: [
                new HostMacro(new HostMacroName('kept'), 'new-value', isPassword: false, id: new HostMacroId($keptId)),
                new HostMacro(new HostMacroName('added'), 'added-value', isPassword: false),
            ],
        ));

        $rows = $this->macroRows($hostId);
        self::assertCount(2, $rows);
        self::assertSame('new-value', $rows[0]['host_macro_value']);
        self::assertSame('set by legacy', $rows[0]['description']);
        self::assertSame('$_HOSTADDED$', $rows[1]['host_macro_name']);
        // The host keeps its group although the host given carries none: only the macros are written.
        self::assertCount(1, $this->connection->fetchAllAssociative('SELECT hostgroup_hg_id FROM hostgroup_relation WHERE host_host_id = :id', ['id' => $hostId]));
    }

    public function testReplaceMacrosNeverTouchesAHostTemplate(): void
    {
        $templateId = $this->createHostTemplate('generic-host');
        $this->connection->insert('on_demand_macro_host', [
            'host_macro_name' => '$_HOSTSHARED$',
            'host_macro_value' => 'tpl-value',
            'host_host_id' => $templateId,
        ]);

        $this->repository->replaceMacros($this->host(
            id: $templateId,
            name: 'generic-host',
            pollerId: $this->createPoller('Central'),
            macros: [],
        ));

        self::assertCount(1, $this->macroRows($templateId));
    }

    public function testReplaceRelationsAndMacrosNeverWritesToAMacroRowTheHostDoesNotOwn(): void
    {
        // Templates keep their macros in the same table: an id that is not one of the host's own rows
        // must never update that row, the host gets a row of its own instead.
        $pollerId = $this->createPoller('Central');
        $templateId = $this->createHostTemplate('generic-host');
        $this->connection->insert('on_demand_macro_host', [
            'host_macro_name' => '$_HOSTSHARED$',
            'host_macro_value' => 'tpl-value',
            'host_host_id' => $templateId,
        ]);
        $templateMacroId = (int) $this->connection->lastInsertId();
        $hostId = $this->createHost('server-01', $pollerId);

        $this->repository->replaceRelationsAndMacros($this->host(
            id: $hostId,
            name: 'server-01',
            pollerId: $pollerId,
            macros: [new HostMacro(new HostMacroName('shared'), 'host-value', isPassword: false, id: new HostMacroId($templateMacroId))],
        ));

        self::assertSame(
            [['host_macro_id' => $templateMacroId, 'host_macro_name' => '$_HOSTSHARED$', 'host_macro_value' => 'tpl-value', 'is_password' => 0, 'description' => null]],
            $this->macroRows($templateId),
        );
        $hostRows = $this->macroRows($hostId);
        self::assertCount(1, $hostRows);
        self::assertNotSame($templateMacroId, $hostRows[0]['host_macro_id']);
        self::assertSame('host-value', $hostRows[0]['host_macro_value']);
    }

    public function testReplaceRelationsAndMacrosReplacesContactsAndContactGroups(): void
    {
        $pollerId = $this->createPoller('Central');
        $oldContact = $this->createContact('old-contact');
        $newContact = $this->createContact('new-contact');
        $oldGroup = $this->createContactGroup('old-cg');
        $newGroup = $this->createContactGroup('new-cg');

        $host = $this->host(
            name: 'server-01',
            pollerId: $pollerId,
            notifications: $this->notificationsWith([$oldContact], [$oldGroup]),
        );
        $this->repository->add($host);
        $hostId = $host->id()->value;

        $this->repository->replaceRelationsAndMacros($this->host(
            id: $hostId,
            name: 'server-01',
            pollerId: $pollerId,
            notifications: $this->notificationsWith([$newContact], [$newGroup]),
        ));

        self::assertSame(
            [$newContact],
            $this->intColumn('SELECT contact_id FROM contact_host_relation WHERE host_host_id = ?', $hostId),
        );
        self::assertSame(
            [$newGroup],
            $this->intColumn('SELECT contactgroup_cg_id FROM contactgroup_host_relation WHERE host_host_id = ?', $hostId),
        );
    }

    public function testReplaceRelationsAndMacrosNeverTouchesAHostTemplate(): void
    {
        $pollerId = $this->createPoller('Central');
        $groupId = $this->createHostGroup('group-01');
        $templateId = $this->createHostTemplate('generic-host');
        $this->connection->insert('on_demand_macro_host', [
            'host_macro_name' => '$_HOSTKEPT$',
            'host_macro_value' => 'tpl-value',
            'host_host_id' => $templateId,
        ]);

        $this->repository->replaceRelationsAndMacros($this->host(
            id: $templateId,
            name: 'generic-host',
            pollerId: $pollerId,
            hostGroupIds: [$groupId],
        ));

        self::assertSame([], $this->intColumn('SELECT hostgroup_hg_id FROM hostgroup_relation WHERE host_host_id = ?', $templateId));
        self::assertCount(1, $this->macroRows($templateId));
    }

    public function testIsNameUsedByHostOrTemplateExcludesTheGivenHost(): void
    {
        $pollerId = $this->createPoller('Central');
        $hostId = $this->createHost('shared-name', $pollerId);
        $otherId = $this->createHost('other-name', $pollerId);

        self::assertTrue($this->repository->isNameUsedByHostOrTemplate(new HostName('shared-name')));
        self::assertFalse($this->repository->isNameUsedByHostOrTemplate(new HostName('shared-name'), new HostId($hostId)));
        self::assertTrue($this->repository->isNameUsedByHostOrTemplate(new HostName('shared-name'), new HostId($otherId)));
    }

    public function testFindAncestorIdsIgnoresTheEditedHostsOwnEdges(): void
    {
        // Chain root -> edited -> mid -> leaf (parent -> child). Editing the middle host replaces its
        // own edges, so from leaf the ancestors reachable *without* those edges are only {leaf, mid}:
        // root (and edited) must be dropped.
        $pollerId = $this->createPoller('Central');
        $root = $this->createHost('root', $pollerId);
        $edited = $this->createHost('edited', $pollerId);
        $mid = $this->createHost('mid', $pollerId);
        $leaf = $this->createHost('leaf', $pollerId);
        $this->linkHostToParent(hostId: $edited, parentId: $root);
        $this->linkHostToParent(hostId: $mid, parentId: $edited);
        $this->linkHostToParent(hostId: $leaf, parentId: $mid);

        // Sanity: without exclusion, the stale chain makes root an ancestor of leaf (the phantom).
        $withoutExclusion = array_map(
            static fn (HostId $id): int => $id->value,
            $this->repository->findAncestorIds(new Collection([new HostId($leaf)], HostId::class))->toArray(),
        );
        self::assertContains($root, $withoutExclusion);

        $withExclusion = array_map(
            static fn (HostId $id): int => $id->value,
            $this->repository->findAncestorIds(new Collection([new HostId($leaf)], HostId::class), new HostId($edited))->toArray(),
        );

        self::assertContains($leaf, $withExclusion);
        self::assertContains($mid, $withExclusion);
        self::assertNotContains($edited, $withExclusion);
        self::assertNotContains($root, $withExclusion);
    }

    /**
     * @param list<int> $hostGroupIds
     * @param list<int> $templateIds
     * @param list<int> $categoryIds
     * @param list<int> $parentHostIds
     * @param list<int> $childHostIds
     * @param list<HostMacro> $macros
     */
    private function host(
        string $name,
        int $pollerId,
        ?int $id = null,
        ?string $alias = null,
        string $address = '127.0.0.1',
        bool $activated = true,
        array $hostGroupIds = [],
        array $templateIds = [],
        array $categoryIds = [],
        ?int $severityId = null,
        array $parentHostIds = [],
        array $childHostIds = [],
        array $macros = [],
        ?Notifications $notifications = null,
    ): Host {
        return new Host(
            id: $id !== null ? new HostId($id) : null,
            name: new HostName($name),
            alias: $alias !== null ? new HostAlias($alias) : null,
            address: new HostAddress($address),
            activated: $activated,
            pollerId: new PollerId($pollerId),
            templateIds: new Collection(array_map(static fn (int $tid): HostTemplateId => new HostTemplateId($tid), $templateIds), HostTemplateId::class),
            hostGroupIds: new Collection(array_map(static fn (int $gid): HostGroupId => new HostGroupId($gid), $hostGroupIds), HostGroupId::class),
            categoryIds: new Collection(array_map(static fn (int $cid): HostCategoryId => new HostCategoryId($cid), $categoryIds), HostCategoryId::class),
            parentHostIds: new Collection(array_map(static fn (int $pid): HostId => new HostId($pid), $parentHostIds), HostId::class),
            childHostIds: new Collection(array_map(static fn (int $cid): HostId => new HostId($cid), $childHostIds), HostId::class),
            severityId: $severityId !== null ? new HostSeverityId($severityId) : null,
            checkOptions: new CheckOptions(null, macros: $macros),
            notifications: $notifications,
        );
    }

    /**
     * @param list<int> $contactIds
     * @param list<int> $contactGroupIds
     */
    private function notificationsWith(array $contactIds, array $contactGroupIds): Notifications
    {
        return new Notifications(
            enabled: TriStateEnum::UseDefault,
            contactIds: new Collection(array_map(static fn (int $cid): NotificationContactId => new NotificationContactId($cid), $contactIds), NotificationContactId::class),
            contactGroupIds: new Collection(array_map(static fn (int $gid): ContactGroupId => new ContactGroupId($gid), $contactGroupIds), ContactGroupId::class),
        );
    }

    private function hostWithNotifications(int $pollerId, ?Notifications $notifications): Host
    {
        return new Host(
            id: null,
            name: new HostName('server-notif-' . uniqid()),
            alias: null,
            address: new HostAddress('10.0.0.3'),
            activated: true,
            pollerId: new PollerId($pollerId),
            templateIds: new Collection([], HostTemplateId::class),
            hostGroupIds: new Collection([], HostGroupId::class),
            notifications: $notifications,
        );
    }

    /**
     * @return list<int>
     */
    private function linkedIds(string $sql, int $hostId): array
    {
        /** @var list<array{id: int|string}> $rows */
        $rows = $this->connection->fetchAllAssociative($sql, [$hostId]);

        return array_map(static fn (array $row): int => (int) $row['id'], $rows);
    }

    private function createContact(string $name): int
    {
        $unique = $name . '-' . uniqid();
        $this->connection->insert('contact', [
            'contact_name' => $unique,
            'contact_alias' => $unique,
            'contact_admin' => '0',
            'contact_register' => '1',
            'contact_activate' => '1',
            'contact_email' => $unique . '@email.com',
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function createContactGroup(string $name): int
    {
        $unique = $name . '-' . uniqid();
        $this->connection->insert('contactgroup', [
            'cg_name' => $unique,
            'cg_alias' => $unique,
            'cg_type' => 'local',
            'cg_activate' => '1',
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function createTimePeriod(string $name): int
    {
        $unique = $name . '-' . uniqid();
        $this->connection->insert('timeperiod', ['tp_name' => $unique, 'tp_alias' => $unique]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @return list<int>
     */
    private function ancestorIdsOf(int $hostId): array
    {
        $ids = array_map(
            static fn (HostId $id): int => $id->value,
            $this->repository->findAncestorIds(new Collection([new HostId($hostId)], HostId::class))->toArray(),
        );
        sort($ids);

        return $ids;
    }

    private function createTimezone(string $name): int
    {
        $this->connection->insert('timezone', [
            'timezone_name' => $name . '-' . bin2hex(random_bytes(4)),
            'timezone_offset' => '+00:00',
            'timezone_dst_offset' => '+00:00',
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function setHostId(Host $host, int $id): void
    {
        $reflection = new \ReflectionProperty(AggregateRoot::class, 'id');
        $reflection->setValue($host, new HostId($id));
    }

    private function findHost(int $hostId): Host
    {
        $host = $this->repository->findOne(new HostId($hostId), TestActingUsers::unrestricted());
        self::assertNotNull($host);

        return $host;
    }

    private function createDependency(): int
    {
        $this->connection->insert('dependency', ['dep_name' => 'dependency-' . bin2hex(random_bytes(4))]);

        return (int) $this->connection->lastInsertId();
    }

    private function dependencyExists(int $dependencyId): bool
    {
        return $this->connection->fetchOne('SELECT dep_id FROM dependency WHERE dep_id = ?', [$dependencyId]) !== false;
    }

    private function createHostCategory(string $name): int
    {
        $this->connection->insert('hostcategories', ['hc_name' => $name, 'hc_alias' => $name]);

        return (int) $this->connection->lastInsertId();
    }

    private function createHostSeverity(string $name, int $level): int
    {
        $this->connection->insert('hostcategories', ['hc_name' => $name, 'hc_alias' => $name, 'level' => $level]);

        return (int) $this->connection->lastInsertId();
    }

    private function linkHostToCategory(int $hostId, int $categoryId): void
    {
        $this->connection->insert('hostcategories_relation', [
            'hostcategories_hc_id' => $categoryId,
            'host_host_id' => $hostId,
        ]);
    }

    private function linkHostToParent(int $hostId, int $parentId): void
    {
        $this->connection->insert('host_hostparent_relation', [
            'host_host_id' => $hostId,
            'host_parent_hp_id' => $parentId,
        ]);
    }

    /**
     * @return list<int>
     */
    private function intColumn(string $sql, int $parameter): array
    {
        /** @var list<int|string> $values */
        $values = $this->connection->fetchFirstColumn($sql, [$parameter]);

        return array_map(static fn (int|string $value): int => (int) $value, $values);
    }

    private function createPoller(string $name): int
    {
        $this->connection->insert('nagios_server', [
            'name' => $name,
            'uid' => random_int(1, PHP_INT_MAX),
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function createHostTemplate(string $name): int
    {
        $this->connection->insert('host', [
            'host_name' => $name,
            'host_register' => '0',
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function createHost(
        string $name,
        int $pollerId,
        ?string $alias = null,
        string $address = '127.0.0.1',
        bool $activated = true,
        ?int $iconId = null,
    ): int {
        $this->connection->insert('host', [
            'host_name' => $name,
            'host_alias' => $alias,
            'host_address' => $address,
            'host_activate' => $activated ? '1' : '0',
            'host_register' => '1',
        ]);
        $hostId = (int) $this->connection->lastInsertId();

        $this->connection->insert('ns_host_relation', [
            'host_host_id' => $hostId,
            'nagios_server_id' => $pollerId,
        ]);

        // Every registered host always has a companion row here in practice (see
        // DbalHostRepository::add()'s own comment), so this helper mirrors that by default.
        $this->connection->insert('extended_host_information', [
            'host_host_id' => $hostId,
            'ehi_icon_image' => $iconId,
        ]);

        return $hostId;
    }

    private function linkHostToTemplate(int $hostId, int $templateId, int $order = 0): void
    {
        $this->connection->insert('host_template_relation', [
            'host_host_id' => $hostId,
            'host_tpl_id' => $templateId,
            '`order`' => $order,
        ]);
    }

    private function createHostGroup(string $name): int
    {
        $this->connection->insert('hostgroup', ['hg_name' => $name]);

        return (int) $this->connection->lastInsertId();
    }

    private function createCheckCommand(string $name): int
    {
        $this->connection->insert('command', [
            'command_name' => $name,
            'command_line' => '$USER1$/check_ping -H $HOSTADDRESS$',
            'command_type' => 2, // check
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function linkHostToGroup(int $hostId, int $groupId): void
    {
        $this->connection->insert('hostgroup_relation', [
            'host_host_id' => $hostId,
            'hostgroup_hg_id' => $groupId,
        ]);
    }

    private function createImage(string $name): int
    {
        $this->connection->insert('view_img', ['img_name' => $name, 'img_path' => $name]);

        return (int) $this->connection->lastInsertId();
    }

    private function linkHostToAcl(int $hostId, int $groupId): void
    {
        $this->realTimeConnection->insert('centreon_acl', [
            'group_id' => $groupId,
            'host_id' => $hostId,
        ]);
    }

    /**
     * @return list<array{host_macro_id: int, host_macro_name: string, host_macro_value: string, is_password: ?int, description: ?string}>
     */
    private function macroRows(int $hostId): array
    {
        /** @var list<array{host_macro_id: int|string, host_macro_name: string, host_macro_value: string, is_password: int|string|null, description: ?string}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT host_macro_id, host_macro_name, host_macro_value, is_password, description
             FROM on_demand_macro_host WHERE host_host_id = ? ORDER BY host_macro_id',
            [$hostId],
        );

        return array_map(
            static fn (array $row): array => [
                'host_macro_id' => (int) $row['host_macro_id'],
                'host_macro_name' => $row['host_macro_name'],
                'host_macro_value' => $row['host_macro_value'],
                'is_password' => $row['is_password'] !== null ? (int) $row['is_password'] : null,
                'description' => $row['description'],
            ],
            $rows,
        );
    }

    private function insertHostMacro(int $hostId, string $name, string $value, bool $isPassword, int $order): void
    {
        $this->connection->insert('on_demand_macro_host', [
            'host_macro_name' => $name,
            'host_macro_value' => $value,
            'is_password' => $isPassword ? 1 : 0,
            'host_host_id' => $hostId,
            'macro_order' => $order,
        ]);
    }
}
