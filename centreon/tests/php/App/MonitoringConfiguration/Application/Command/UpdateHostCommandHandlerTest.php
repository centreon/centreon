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

namespace Tests\App\MonitoringConfiguration\Application\Command;

use App\MonitoringConfiguration\Application\Command\UpdateHostCommand;
use App\MonitoringConfiguration\Application\Command\UpdateHostCommandHandler;
use App\MonitoringConfiguration\Domain\Aggregate\CheckOptions;
use App\MonitoringConfiguration\Domain\Aggregate\Command\Command;
use App\MonitoringConfiguration\Domain\Aggregate\Command\CommandId;
use App\MonitoringConfiguration\Domain\Aggregate\Command\CommandLine;
use App\MonitoringConfiguration\Domain\Aggregate\Command\CommandName;
use App\MonitoringConfiguration\Domain\Aggregate\Command\CommandTypeEnum;
use App\MonitoringConfiguration\Domain\Aggregate\ContactGroup\ContactGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\DataProcessing;
use App\MonitoringConfiguration\Domain\Aggregate\GlobalMacro\GlobalMacro;
use App\MonitoringConfiguration\Domain\Aggregate\Host\Host;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostAddress;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostName;
use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroup;
use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupName;
use App\MonitoringConfiguration\Domain\Aggregate\HostMacro;
use App\MonitoringConfiguration\Domain\Aggregate\HostMacroChange;
use App\MonitoringConfiguration\Domain\Aggregate\HostMacroId;
use App\MonitoringConfiguration\Domain\Aggregate\HostMacroName;
use App\MonitoringConfiguration\Domain\Aggregate\HostMacroParentEnum;
use App\MonitoringConfiguration\Domain\Aggregate\HostSeverity\HostSeverityId;
use App\MonitoringConfiguration\Domain\Aggregate\HostSeverity\HostSeverityName;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplate;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateName;
use App\MonitoringConfiguration\Domain\Aggregate\NotificationContact\NotificationContactId;
use App\MonitoringConfiguration\Domain\Aggregate\NotificationOptionEnum;
use App\MonitoringConfiguration\Domain\Aggregate\Notifications;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\BrokerInformation;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\ConnectorConfiguration;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\EngineInformation;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\GorgoneConfiguration;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\Poller;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerAddress;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerCommand;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerName;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerTypeEnum;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerUid;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\TrapConfiguration;
use App\MonitoringConfiguration\Domain\Aggregate\SnmpCommunity;
use App\MonitoringConfiguration\Domain\Event\HostDisabled;
use App\MonitoringConfiguration\Domain\Event\HostEnabled;
use App\MonitoringConfiguration\Domain\Event\HostServicesDeploymentRequested;
use App\MonitoringConfiguration\Domain\Event\HostTemplateServicesCleanupRequested;
use App\MonitoringConfiguration\Domain\Event\HostUpdated;
use App\MonitoringConfiguration\Domain\Event\HostVaultPurgeRequested;
use App\MonitoringConfiguration\Domain\Exception\CircularHostRelationException;
use App\MonitoringConfiguration\Domain\Exception\HostAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\HostMacroNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\HostMacroPasswordUnmaskedException;
use App\MonitoringConfiguration\Domain\Exception\HostMacroValueRequiredException;
use App\MonitoringConfiguration\Domain\Exception\HostNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\HostTemplateNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\UnlicensedHostTemplatesException;
use App\MonitoringConfiguration\Domain\Exception\VaultWriteFailedException;
use App\MonitoringConfiguration\Domain\Repository\CommandRepository;
use App\MonitoringConfiguration\Domain\Repository\HostCategoryRepository;
use App\MonitoringConfiguration\Domain\Repository\HostGroupRepository;
use App\MonitoringConfiguration\Domain\Repository\HostRepository;
use App\MonitoringConfiguration\Domain\Repository\HostSeverityRepository;
use App\MonitoringConfiguration\Domain\Repository\HostTemplateRepository;
use App\MonitoringConfiguration\Domain\Repository\PollerRepository;
use App\MonitoringConfiguration\Domain\Repository\TimezoneRepository;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Repository\ResourceAccessRepository;
use App\Shared\Application\Vault\VaultCredentialWriter;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\Aggregate\AggregateRootId;
use App\Shared\Domain\Aggregate\TriStateEnum;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Event\EventBus;
use App\Shared\Domain\Repository\OptionRepository;
use App\Shared\Domain\VaultInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeCommandRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeHostCategoryRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeHostGroupRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeHostRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeHostSeverityRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeHostTemplateRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakePollerRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeTimezoneRepository;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;
use Tests\App\Shared\Double\EventBusSpy;
use Tests\App\Shared\Double\FakeOptionRepository;
use Tests\App\Shared\Double\FakeVault;
use Tests\App\Shared\Infrastructure\Messenger\Double\LoggerSpy;

final class UpdateHostCommandHandlerTest extends KernelTestCase
{
    private UpdateHostCommandHandler $handler;

    private FakeHostRepository $hostRepository;

    private FakePollerRepository $pollerRepository;

    private FakeVault $vault;

    private FakeCommandRepository $commandRepository;

    private EventBusSpy $eventBus;

    private FakeHostTemplateRepository $hostTemplateRepository;

    private FakeHostGroupRepository $hostGroupRepository;

    private FakeHostSeverityRepository $hostSeverityRepository;

    private FakeResourceAccessRepository $resourceAccessRepository;

    private LoggerSpy $logger;

    protected function setUp(): void
    {
        $container = self::getContainer();

        $this->hostRepository = new FakeHostRepository();
        $this->pollerRepository = new FakePollerRepository();
        $this->commandRepository = new FakeCommandRepository();
        $this->vault = new FakeVault();
        $this->vault->vaultEnabled = false;

        $this->eventBus = new EventBusSpy();
        $this->hostTemplateRepository = new FakeHostTemplateRepository();

        $this->hostGroupRepository = new FakeHostGroupRepository();
        $this->hostSeverityRepository = new FakeHostSeverityRepository();
        $this->resourceAccessRepository = $this->hostRepository->resourceAccess;
        // A restricted actor sees the host under test, as they must to edit it.
        $this->resourceAccessRepository->accessibleHostIds = new Collection([new HostId(10)], HostId::class);

        $container->set(HostRepository::class, $this->hostRepository);
        $container->set(PollerRepository::class, $this->pollerRepository);
        $container->set(HostGroupRepository::class, $this->hostGroupRepository);
        $container->set(CommandRepository::class, $this->commandRepository);
        $container->set(ResourceAccessRepository::class, $this->resourceAccessRepository);
        $container->set(OptionRepository::class, new FakeOptionRepository());
        $container->set(VaultInterface::class, $this->vault);
        $container->set(VaultCredentialWriter::class, new VaultCredentialWriter($this->vault));
        $container->set(EventBus::class, $this->eventBus);
        $container->set(HostCategoryRepository::class, new FakeHostCategoryRepository());
        $container->set(HostSeverityRepository::class, $this->hostSeverityRepository);
        $container->set(TimezoneRepository::class, new FakeTimezoneRepository());
        $container->set(HostTemplateRepository::class, $this->hostTemplateRepository);

        $this->logger = new LoggerSpy();
        $container->set(LoggerInterface::class, $this->logger);

        /** @var UpdateHostCommandHandler $handler */
        $handler = $container->get(UpdateHostCommandHandler::class);
        $this->handler = $handler;
    }

    public function testItUpdatesTheHost(): void
    {
        $this->addPoller(1);
        $this->seedHost(10, name: 'server-old');

        $host = ($this->handler)($this->command(10, name: 'server-new'));

        self::assertSame(10, $host->id()->value);
        self::assertSame('server-new', $host->name->value);
        self::assertSame('server-new', $this->hostRepository->findOne(new HostId(10), TestActingUsers::unrestricted())?->name->value);
    }

    public function testItRejectsAnUnknownHost(): void
    {
        $this->addPoller(1);

        $this->expectException(HostNotFoundException::class);

        ($this->handler)($this->command(404));
    }

    public function testItRejectsADuplicateNameFromAnotherHost(): void
    {
        $this->addPoller(1);
        $this->seedHost(10, name: 'server-a');
        $this->seedHost(20, name: 'server-b');

        $this->expectException(HostAlreadyExistsException::class);

        ($this->handler)($this->command(10, name: 'server-b'));
    }

    public function testItAllowsTheHostToKeepItsOwnName(): void
    {
        $this->addPoller(1);
        $this->seedHost(10, name: 'server-a');

        $host = ($this->handler)($this->command(10, name: 'server-a'));

        self::assertSame('server-a', $host->name->value);
    }

    public function testItChangesTheActivationState(): void
    {
        $this->addPoller(1);
        $this->seedHost(10, activated: true);

        $host = ($this->handler)($this->command(10, activated: false));

        self::assertFalse($host->activated);
    }

    public function testItDispatchesHostUpdatedWhenALoggedFieldChanges(): void
    {
        $this->addPoller(1);
        $this->seedHost(10, name: 'server-old');

        ($this->handler)($this->command(10, name: 'server-new'));

        // A non-activation change: a single "change" line, no enable/disable.
        self::assertTrue($this->eventBus->shouldHaveDispatched(HostUpdated::class));
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(HostEnabled::class));
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(HostDisabled::class));
    }

    public function testItDispatchesNothingOnANoOpUpdate(): void
    {
        $this->addPoller(1);
        $this->seedHost(10);

        // Same values as stored: ISO with legacy, which logs nothing and, here, triggers no side effect.
        ($this->handler)($this->command(10));

        self::assertTrue($this->eventBus->shouldNotHaveDispatched(HostUpdated::class));
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(HostEnabled::class));
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(HostDisabled::class));
    }

    public function testItDispatchesOnlyAnEnableWhenOnlyActivationIsTurnedOn(): void
    {
        $this->addPoller(1);
        $this->seedHost(10, activated: false);

        ($this->handler)($this->command(10, activated: true));

        self::assertTrue($this->eventBus->shouldHaveDispatched(HostEnabled::class));
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(HostDisabled::class));
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(HostUpdated::class));
    }

    public function testItDispatchesOnlyADisableWhenOnlyActivationIsTurnedOff(): void
    {
        $this->addPoller(1);
        $this->seedHost(10, activated: true);

        ($this->handler)($this->command(10, activated: false));

        self::assertTrue($this->eventBus->shouldHaveDispatched(HostDisabled::class));
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(HostEnabled::class));
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(HostUpdated::class));
    }

    public function testItDispatchesBothADisableAndAChangeWhenActivationAndAnotherFieldChange(): void
    {
        $this->addPoller(1);
        $this->seedHost(10, name: 'server-old', activated: true);

        ($this->handler)($this->command(10, name: 'server-new', activated: false));

        // Legacy writes two lines here (disable + change); mirror both events.
        self::assertTrue($this->eventBus->shouldHaveDispatched(HostDisabled::class));
        self::assertTrue($this->eventBus->shouldHaveDispatched(HostUpdated::class));
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(HostEnabled::class));
    }

    public function testItCarriesThePreviousPollerWhenThePollerChanged(): void
    {
        $this->addPoller(1);
        $this->addPoller(2);
        $this->seedHost(10, pollerId: 1);

        ($this->handler)($this->command(10, pollerId: 2));

        /** @var list<HostUpdated> $events */
        $events = $this->eventBus->getDispatchedEvents(HostUpdated::class);
        self::assertSame(1, $events[0]->previousPollerId?->value);
    }

    public function testItLeavesThePreviousPollerNullWhenUnchanged(): void
    {
        $this->addPoller(1);
        $this->seedHost(10, name: 'server-old', pollerId: 1);

        // Another field changes so a "change" line is produced, but the poller is the same.
        ($this->handler)($this->command(10, name: 'server-new', pollerId: 1));

        /** @var list<HostUpdated> $events */
        $events = $this->eventBus->getDispatchedEvents(HostUpdated::class);
        self::assertNull($events[0]->previousPollerId);
    }

    public function testItReusesTheExistingVaultUuidForTheSnmpCommunity(): void
    {
        $this->addPoller(1);
        $this->vault->vaultEnabled = true;
        $existingReference = 'secret::vault::monitoring/hosts/existing-uuid::_HOSTSNMPCOMMUNITY';
        $this->vault->extractedUuids[$existingReference] = 'existing-uuid';
        $this->seedHost(10, snmpCommunity: new SnmpCommunity($existingReference));

        ($this->handler)($this->command(10, snmpCommunity: 'new-community'));

        self::assertNotEmpty($this->vault->writeManyCalls);
        self::assertSame('existing-uuid', $this->vault->writeManyCalls[0]['uuid']);
    }

    public function testRewritingOnlyTheVaultedSnmpCommunitySavesTheHostAndLogsAChange(): void
    {
        $this->addPoller(1);
        $this->vault->vaultEnabled = true;
        $reference = 'secret::vault::monitoring/hosts/existing-uuid::_HOSTSNMPCOMMUNITY';
        $this->seedHost(10, snmpCommunity: new SnmpCommunity($reference));

        $host = ($this->handler)($this->command(10, snmpCommunity: 'new-community'));

        // The reference is unchanged, the secret behind it is not.
        self::assertSame($reference, $host->snmpCommunity?->value);
        self::assertCount(1, $this->hostRepository->updatedHosts);
        /** @var list<HostUpdated> $events */
        $events = $this->eventBus->getDispatchedEvents(HostUpdated::class);
        self::assertCount(1, $events);
        self::assertTrue($events[0]->loggable);
    }

    public function testItRequestsADeferredVaultPurgeWhenAllSecretsAreRemoved(): void
    {
        $this->addPoller(1);
        $this->vault->vaultEnabled = true;
        $existingReference = 'secret::vault::monitoring/hosts/existing-uuid::_HOSTSNMPCOMMUNITY';
        $this->vault->extractedUuids[$existingReference] = 'existing-uuid';
        $this->seedHost(10, snmpCommunity: new SnmpCommunity($existingReference));

        // No SNMP community and no password macro in the new payload.
        ($this->handler)($this->command(10, snmpCommunity: null));

        // The purge is deferred (post-commit) via the event carrying the pre-update host, never done
        // inline, so a rollback cannot destroy a live secret.
        self::assertTrue($this->eventBus->shouldHaveDispatched(HostVaultPurgeRequested::class));
        self::assertEmpty($this->vault->deleteCalls);
        /** @var list<HostVaultPurgeRequested> $events */
        $events = $this->eventBus->getDispatchedEvents(HostVaultPurgeRequested::class);
        self::assertSame('existing-uuid', $events[0]->host->getVaultUuid($this->vault));
        // The save succeeded: failing to tidy up the emptied entry must not fail the request.
        self::assertTrue($events[0]->bestEffort);
        self::assertSame(['_HOSTSNMPCOMMUNITY'], $this->vault->writeManyCalls[0]['deletes']);
    }

    public function testAFailedSnmpCommunityVaultWriteSavesNothing(): void
    {
        $this->addPoller(1);
        $this->vault->vaultEnabled = true;
        $this->vault->writeThrows = true;
        $this->seedHost(10, name: 'server-old');

        try {
            ($this->handler)($this->command(10, name: 'server-new', snmpCommunity: 'new-community'));
            self::fail('A failed vault write must be reported.');
        } catch (VaultWriteFailedException $exception) {
            self::assertInstanceOf(\RuntimeException::class, $exception->getPrevious());
        }

        self::assertSame([], $this->hostRepository->updatedHosts);
        self::assertSame([], $this->eventBus->getDispatchedEvents(HostUpdated::class));
    }

    public function testAFailedPasswordMacroVaultWriteSavesNothing(): void
    {
        $this->addPoller(1);
        $this->vault->vaultEnabled = true;
        $this->vault->writeThrows = true;
        $this->seedHost(10);

        $this->expectException(VaultWriteFailedException::class);

        ($this->handler)($this->command(10, macroChanges: [
            new HostMacroChange(new HostMacroName('pwd'), 'plain-secret', isPassword: true),
        ]));
    }

    public function testAFailureAfterAVaultWriteIsLoggedAsAnError(): void
    {
        $this->addPoller(1);
        $this->vault->vaultEnabled = true;
        $existingReference = 'secret::vault::monitoring/hosts/existing-uuid::_HOSTSNMPCOMMUNITY';
        $this->vault->extractedUuids[$existingReference] = 'existing-uuid';
        $this->seedHost(10, snmpCommunity: new SnmpCommunity($existingReference));
        $failure = new \RuntimeException('database down');
        $this->hostRepository->updateThrows = $failure;

        try {
            ($this->handler)($this->command(10, snmpCommunity: 'new-community'));
            self::fail('The failure must be rethrown.');
        } catch (\RuntimeException $exception) {
            self::assertSame($failure, $exception);
        }

        // The vault now holds the new community while the rolled-back row still references it.
        self::assertCount(1, $this->logger->errorMessages);
        self::assertSame(10, $this->logger->errorMessages[0]['context']['host_id']);
        self::assertSame($failure, $this->logger->errorMessages[0]['context']['exception']);
    }

    public function testAFailureWithoutAVaultWriteLogsNothing(): void
    {
        $this->addPoller(1);
        $this->vault->vaultEnabled = true;
        $this->seedHost(10, name: 'server-old', snmpCommunity: null);
        $this->hostRepository->updateThrows = new \RuntimeException('database down');

        try {
            ($this->handler)($this->command(10, name: 'server-new', snmpCommunity: null));
            self::fail('The failure must be rethrown.');
        } catch (\RuntimeException) {
        }

        self::assertSame([], $this->logger->errorMessages);
    }

    public function testAFailedVaultWriteLogsNoDivergence(): void
    {
        $this->addPoller(1);
        $this->vault->vaultEnabled = true;
        $this->vault->writeThrows = true;
        $this->seedHost(10);

        try {
            ($this->handler)($this->command(10, snmpCommunity: 'new-community'));
            self::fail('A failed vault write must be reported.');
        } catch (VaultWriteFailedException) {
        }

        self::assertSame([], $this->logger->errorMessages);
    }

    public function testItIgnoresAVaultReferenceSentAsTheSnmpCommunity(): void
    {
        $this->addPoller(1);
        $this->vault->vaultEnabled = true;
        $existingReference = 'secret::vault::monitoring/hosts/existing-uuid::_HOSTSNMPCOMMUNITY';
        $this->vault->extractedUuids[$existingReference] = 'existing-uuid';
        $this->seedHost(10, snmpCommunity: new SnmpCommunity($existingReference));

        $host = ($this->handler)($this->command(10, snmpCommunity: 'secret::vault::monitoring/hosts/other-uuid::_HOSTSNMPCOMMUNITY'));

        self::assertSame($existingReference, $host->snmpCommunity?->value);
        self::assertSame([], $this->vault->writeManyCalls);
    }

    public function testItDoesNotRequestAVaultPurgeWhenASecretSurvives(): void
    {
        $this->addPoller(1);
        $this->vault->vaultEnabled = true;
        $existingReference = 'secret::vault::monitoring/hosts/existing-uuid::_HOSTSNMPCOMMUNITY';
        $this->vault->extractedUuids[$existingReference] = 'existing-uuid';
        $this->seedHost(10, snmpCommunity: new SnmpCommunity($existingReference));

        // A new SNMP community keeps a secret on the host, so the entry must not be purged.
        ($this->handler)($this->command(10, snmpCommunity: 'still-secret'));

        self::assertTrue($this->eventBus->shouldNotHaveDispatched(HostVaultPurgeRequested::class));
    }

    public function testItDoesNotRequestAVaultPurgeWhenTheHostNeverHadASecret(): void
    {
        $this->addPoller(1);
        $this->vault->vaultEnabled = true;
        $this->seedHost(10, snmpCommunity: null);

        ($this->handler)($this->command(10, snmpCommunity: null));

        self::assertTrue($this->eventBus->shouldNotHaveDispatched(HostVaultPurgeRequested::class));
    }

    public function testItUpdatesADirectMacroInPlace(): void
    {
        // R5: a direct macro referred to by id keeps that id through a rename and a new value, so it
        // is updated rather than replaced.
        $this->addPoller(1);
        $this->seedHost(10, macros: [new HostMacro(new HostMacroName('old'), 'v1', isPassword: false, id: new HostMacroId(5))]);

        $host = ($this->handler)($this->command(10, macroChanges: [
            new HostMacroChange(new HostMacroName('new'), 'v2', isPassword: false, id: new HostMacroId(5)),
        ]));

        self::assertCount(1, $host->checkOptions->macros);
        self::assertSame(5, $host->checkOptions->macros[0]->id?->value);
        self::assertSame('NEW', $host->checkOptions->macros[0]->name->value);
        self::assertSame('v2', $host->checkOptions->macros[0]->value);
    }

    public function testItKeepsAStoredPasswordWhenItsValueIsNotResent(): void
    {
        // R1: a password is never echoed back, so a null value keeps the stored one.
        $this->addPoller(1);
        $this->seedHost(10, macros: [new HostMacro(new HostMacroName('pwd'), 'stored-secret', isPassword: true, id: new HostMacroId(5))]);

        $host = ($this->handler)($this->command(10, macroChanges: [
            new HostMacroChange(new HostMacroName('pwd'), null, isPassword: true, id: new HostMacroId(5)),
        ]));

        self::assertSame('stored-secret', $host->checkOptions->macros[0]->value);
        self::assertSame(5, $host->checkOptions->macros[0]->id?->value);
    }

    public function testItDropsADirectMacroNoLongerSubmitted(): void
    {
        $this->addPoller(1);
        $this->seedHost(10, macros: [
            new HostMacro(new HostMacroName('kept'), 'a', isPassword: false, id: new HostMacroId(5)),
            new HostMacro(new HostMacroName('dropped'), 'b', isPassword: false, id: new HostMacroId(6)),
        ]);

        $host = ($this->handler)($this->command(10, macroChanges: [
            new HostMacroChange(new HostMacroName('kept'), 'a', isPassword: false, id: new HostMacroId(5)),
        ]));

        self::assertCount(1, $host->checkOptions->macros);
        self::assertSame('KEPT', $host->checkOptions->macros[0]->name->value);
    }

    public function testItRejectsADirectMacroIdTheHostDoesNotOwn(): void
    {
        $this->addPoller(1);
        $this->seedHost(10, macros: [new HostMacro(new HostMacroName('own'), 'a', isPassword: false, id: new HostMacroId(5))]);

        $this->expectException(HostMacroNotFoundException::class);

        ($this->handler)($this->command(10, macroChanges: [
            new HostMacroChange(new HostMacroName('own'), 'a', isPassword: false, id: new HostMacroId(99)),
        ]));
    }

    public function testAChangedInheritedMacroBecomesANewDirectMacroLeavingTheTemplateUntouched(): void
    {
        // R4/R6: an inherited macro is addressed by its template id, but changing it never writes to
        // the template: the host gets its own macro, with no id until it is inserted.
        $this->addPoller(1);
        $templateMacro = new HostMacro(new HostMacroName('shared'), 'tpl-value', isPassword: false, id: new HostMacroId(70));
        $this->hostTemplateRepository->hostTemplates[7] = new HostTemplate(
            new HostTemplateId(7),
            new HostTemplateName('generic-host'),
            new CheckOptions(null, macros: [$templateMacro]),
        );
        $templateIds = new Collection([new HostTemplateId(7)], HostTemplateId::class);
        $this->seedHost(10, templateIds: $templateIds);

        $host = ($this->handler)($this->command(10, templateIds: $templateIds, macroChanges: [
            new HostMacroChange(new HostMacroName('shared'), 'host-value', isPassword: false, id: new HostMacroId(70), parent: HostMacroParentEnum::Template),
        ]));

        self::assertCount(1, $host->checkOptions->macros);
        $macro = $host->checkOptions->macros[0];
        self::assertTrue($macro->isDirect());
        self::assertNull($macro->id);
        self::assertSame('SHARED', $macro->name->value);
        self::assertSame('host-value', $macro->value);
        self::assertSame('tpl-value', $templateMacro->value);
    }

    public function testAnUntouchedInheritedMacroEchoedBackStaysInherited(): void
    {
        // R7: resending an inherited macro as read never materialises a copy on the host.
        $this->addPoller(1);
        $this->hostTemplateRepository->hostTemplates[7] = new HostTemplate(
            new HostTemplateId(7),
            new HostTemplateName('generic-host'),
            new CheckOptions(null, macros: [new HostMacro(new HostMacroName('shared'), 'tpl-value', isPassword: false, id: new HostMacroId(70))]),
        );
        $templateIds = new Collection([new HostTemplateId(7)], HostTemplateId::class);
        $this->seedHost(10, templateIds: $templateIds);

        $host = ($this->handler)($this->command(10, templateIds: $templateIds, macroChanges: [
            new HostMacroChange(new HostMacroName('shared'), 'tpl-value', isPassword: false, id: new HostMacroId(70), parent: HostMacroParentEnum::Template),
        ]));

        self::assertSame([], $host->checkOptions->macros);
    }

    public function testADirectOverrideSetBackToTheInheritedValueCollapsesToInherited(): void
    {
        // R7: an override equal to the macro it shadows is dropped, the host inherits again.
        $this->addPoller(1);
        $this->hostTemplateRepository->hostTemplates[7] = new HostTemplate(
            new HostTemplateId(7),
            new HostTemplateName('generic-host'),
            new CheckOptions(null, macros: [new HostMacro(new HostMacroName('shared'), 'tpl-value', isPassword: false, id: new HostMacroId(70))]),
        );
        $templateIds = new Collection([new HostTemplateId(7)], HostTemplateId::class);
        $this->seedHost(
            10,
            macros: [new HostMacro(new HostMacroName('shared'), 'override', isPassword: false, id: new HostMacroId(5))],
            templateIds: $templateIds,
        );

        $host = ($this->handler)($this->command(10, templateIds: $templateIds, macroChanges: [
            new HostMacroChange(new HostMacroName('shared'), 'tpl-value', isPassword: false, id: new HostMacroId(5)),
        ]));

        self::assertSame([], $host->checkOptions->macros);
    }

    public function testAPromotedTemplatePasswordIsCopiedUnderTheHostOwnVaultEntry(): void
    {
        // R4 with a vault: the template's secret is copied under the host's existing entry, never
        // shared through the template's path.
        $this->addPoller(1);
        $this->vault->vaultEnabled = true;
        $hostReference = 'secret::vault::monitoring/hosts/host-uuid::_HOSTSNMPCOMMUNITY';
        $this->vault->extractedUuids[$hostReference] = 'host-uuid';
        $templateSecret = 'secret::vault::monitoring/hosts/tpl-uuid::_HOSTTPLPWD';
        $this->vault->extractedUuids[$templateSecret] = 'tpl-uuid';
        $this->vault->resolved[$templateSecret] = 'tpl-secret';
        $this->hostTemplateRepository->hostTemplates[7] = new HostTemplate(
            new HostTemplateId(7),
            new HostTemplateName('generic-host'),
            new CheckOptions(null, macros: [new HostMacro(new HostMacroName('tplpwd'), $templateSecret, isPassword: true, id: new HostMacroId(70))]),
        );
        $templateIds = new Collection([new HostTemplateId(7)], HostTemplateId::class);
        $this->seedHost(10, snmpCommunity: new SnmpCommunity($hostReference), templateIds: $templateIds);

        $host = ($this->handler)($this->command(10, snmpCommunity: 'public', templateIds: $templateIds, macroChanges: [
            new HostMacroChange(new HostMacroName('mypwd'), null, isPassword: true, id: new HostMacroId(70), parent: HostMacroParentEnum::Template),
        ]));

        $macroWrite = null;
        foreach ($this->vault->writeManyCalls as $call) {
            if (array_key_exists('_HOSTMYPWD', $call['secrets'])) {
                $macroWrite = $call;
            }
        }
        self::assertNotNull($macroWrite, 'The promoted password should have been written to the vault.');
        self::assertSame('tpl-secret', $macroWrite['secrets']['_HOSTMYPWD']);
        self::assertSame('host-uuid', $macroWrite['uuid']);
        self::assertNull($host->checkOptions->macros[0]->id);
        self::assertStringNotContainsString('tpl-uuid', $host->checkOptions->macros[0]->value);
    }

    /**
     * The macro changes are checked before any secret is written: clearing the community in the
     * same request as an unknown macro id must not delete the community's key from the vault,
     * which the stored host, left unchanged by the rejected request, still points to.
     */
    public function testAnUnknownMacroIdLeavesTheVaultUntouched(): void
    {
        $this->addPoller(1);
        $this->vault->vaultEnabled = true;
        $this->seedHost(
            10,
            snmpCommunity: new SnmpCommunity('secret::vault::monitoring/hosts/host-uuid::_HOSTSNMPCOMMUNITY'),
        );

        try {
            ($this->handler)($this->command(10, snmpCommunity: null, macroChanges: [
                new HostMacroChange(new HostMacroName('stale'), 'a', isPassword: false, id: new HostMacroId(99)),
            ]));
            self::fail('An unknown macro id must be rejected.');
        } catch (HostMacroNotFoundException) {
        }

        self::assertSame([], $this->vault->writeManyCalls);
        self::assertSame([], $this->hostRepository->updatedHosts);
    }

    public function testAMissingMacroValueLeavesTheVaultUntouched(): void
    {
        $this->addPoller(1);
        $this->vault->vaultEnabled = true;
        $this->seedHost(
            10,
            snmpCommunity: new SnmpCommunity('secret::vault::monitoring/hosts/host-uuid::_HOSTSNMPCOMMUNITY'),
            macros: [new HostMacro(new HostMacroName('plain'), 'a', isPassword: false, id: new HostMacroId(5))],
        );

        try {
            // A null value keeps the stored one, which only a stored password allows: 'plain' is not one.
            ($this->handler)($this->command(10, snmpCommunity: 'new-community', macroChanges: [
                new HostMacroChange(new HostMacroName('plain'), null, isPassword: true, id: new HostMacroId(5)),
            ]));
            self::fail('A missing value on a plain macro must be rejected.');
        } catch (HostMacroValueRequiredException) {
        }

        self::assertSame([], $this->vault->writeManyCalls);
        self::assertSame([], $this->hostRepository->updatedHosts);
    }

    public function testEmptyingTheSnmpCommunityRemovesItsKeyFromTheVault(): void
    {
        // A password macro keeps the entry alive, but the community's key must not linger in it.
        $this->addPoller(1);
        $this->vault->vaultEnabled = true;
        $this->seedHost(
            10,
            snmpCommunity: new SnmpCommunity('secret::vault::monitoring/hosts/host-uuid::_HOSTSNMPCOMMUNITY'),
            macros: [new HostMacro(new HostMacroName('pwd'), 'secret::vault::monitoring/hosts/host-uuid::_HOSTPWD', isPassword: true, id: new HostMacroId(5))],
        );

        ($this->handler)($this->command(10, snmpCommunity: null, macroChanges: [
            new HostMacroChange(new HostMacroName('pwd'), null, isPassword: true, id: new HostMacroId(5)),
        ]));

        self::assertCount(1, $this->vault->writeManyCalls);
        self::assertSame('host-uuid', $this->vault->writeManyCalls[0]['uuid']);
        self::assertSame([], $this->vault->writeManyCalls[0]['secrets']);
        self::assertSame(['_HOSTSNMPCOMMUNITY'], $this->vault->writeManyCalls[0]['deletes']);
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(HostVaultPurgeRequested::class));
    }

    public function testANewPasswordMacroJoinsTheHostExistingVaultEntry(): void
    {
        // Legacy keeps every secret of a host (SNMP community + password macros) under one entry.
        $this->addPoller(1);
        $this->vault->vaultEnabled = true;
        $community = 'secret::vault::monitoring/hosts/host-uuid::_HOSTSNMPCOMMUNITY';
        $this->seedHost(10, snmpCommunity: new SnmpCommunity($community));

        $host = ($this->handler)($this->command(10, snmpCommunity: 'public', macroChanges: [
            new HostMacroChange(new HostMacroName('pwd'), 'plain-secret', isPassword: true),
        ]));

        self::assertSame($community, $host->snmpCommunity?->value);
        self::assertSame('secret::vault::monitoring/hosts/host-uuid::_HOSTPWD', $host->checkOptions->macros[0]->value);
        foreach ($this->vault->writeManyCalls as $call) {
            self::assertSame('host-uuid', $call['uuid']);
        }
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(HostVaultPurgeRequested::class));
    }

    public function testAPasswordMacroOnAHostWithoutSecretMintsAnEntry(): void
    {
        $this->addPoller(1);
        $this->vault->vaultEnabled = true;
        $this->seedHost(10);

        $host = ($this->handler)($this->command(10, macroChanges: [
            new HostMacroChange(new HostMacroName('pwd'), 'plain-secret', isPassword: true),
        ]));

        self::assertCount(1, $this->vault->writeManyCalls);
        self::assertNull($this->vault->writeManyCalls[0]['uuid']);
        self::assertSame(['_HOSTPWD' => 'plain-secret'], $this->vault->writeManyCalls[0]['secrets']);
        self::assertSame('secret::vault::monitoring/hosts/new-uuid::_HOSTPWD', $host->checkOptions->macros[0]->value);
    }

    public function testRemovingAPasswordMacroClearsItsKeyAndKeepsTheEntry(): void
    {
        $this->addPoller(1);
        $this->vault->vaultEnabled = true;
        $community = 'secret::vault::monitoring/hosts/host-uuid::_HOSTSNMPCOMMUNITY';
        $this->seedHost(
            10,
            snmpCommunity: new SnmpCommunity($community),
            macros: [new HostMacro(new HostMacroName('pwd'), 'secret::vault::monitoring/hosts/host-uuid::_HOSTPWD', isPassword: true, id: new HostMacroId(5))],
        );
        $this->vault->writtenPaths['_HOSTSNMPCOMMUNITY'] = $community;

        $host = ($this->handler)($this->command(10, snmpCommunity: 'public'));

        self::assertSame([], $host->checkOptions->macros);
        $deletes = array_merge(...array_column($this->vault->writeManyCalls, 'deletes'));
        self::assertSame(['_HOSTPWD'], $deletes);
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(HostVaultPurgeRequested::class));
    }

    public function testRemovingTheLastPasswordMacroRequestsAPurge(): void
    {
        $this->addPoller(1);
        $this->vault->vaultEnabled = true;
        $this->seedHost(10, macros: [
            new HostMacro(new HostMacroName('pwd'), 'secret::vault::monitoring/hosts/host-uuid::_HOSTPWD', isPassword: true, id: new HostMacroId(5)),
        ]);

        ($this->handler)($this->command(10));

        /** @var list<HostVaultPurgeRequested> $events */
        $events = $this->eventBus->getDispatchedEvents(HostVaultPurgeRequested::class);
        self::assertCount(1, $events);
        self::assertSame('host-uuid', $events[0]->host->getVaultUuid($this->vault));
    }

    public function testRenamingAPasswordMacroKeepsItsSecret(): void
    {
        // The macro keeps its id and its secret, moved under the key of its new name.
        $this->addPoller(1);
        $this->vault->vaultEnabled = true;
        $reference = 'secret::vault::monitoring/hosts/host-uuid::_HOSTPWD';
        $this->vault->resolved = [$reference => 's3cr3t'];
        $this->seedHost(10, macros: [new HostMacro(new HostMacroName('pwd'), $reference, isPassword: true, id: new HostMacroId(5))]);

        $host = ($this->handler)($this->command(10, macroChanges: [
            new HostMacroChange(new HostMacroName('renamed'), null, isPassword: true, id: new HostMacroId(5)),
        ]));

        $macro = $host->checkOptions->macros[0];
        self::assertSame(
            ['RENAMED', 5, 'secret::vault::monitoring/hosts/host-uuid::_HOSTRENAMED'],
            [$macro->name->value, $macro->id?->value, $macro->value],
        );
        self::assertCount(1, $this->vault->writeManyCalls);
        self::assertSame(['_HOSTRENAMED' => 's3cr3t'], $this->vault->writeManyCalls[0]['secrets']);
        self::assertSame(['_HOSTPWD'], $this->vault->writeManyCalls[0]['deletes']);
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(HostVaultPurgeRequested::class));
    }

    public function testANewPasswordValueIsRewrittenInTheHostEntry(): void
    {
        $this->addPoller(1);
        $this->vault->vaultEnabled = true;
        $this->seedHost(10, macros: [
            new HostMacro(new HostMacroName('pwd'), 'secret::vault::monitoring/hosts/host-uuid::_HOSTPWD', isPassword: true, id: new HostMacroId(5)),
        ]);

        $host = ($this->handler)($this->command(10, macroChanges: [
            new HostMacroChange(new HostMacroName('pwd'), 'new-secret', isPassword: true, id: new HostMacroId(5)),
        ]));

        self::assertCount(1, $this->vault->writeManyCalls);
        self::assertSame('host-uuid', $this->vault->writeManyCalls[0]['uuid']);
        self::assertSame(['_HOSTPWD' => 'new-secret'], $this->vault->writeManyCalls[0]['secrets']);
        self::assertSame('secret::vault::monitoring/hosts/host-uuid::_HOSTPWD', $host->checkOptions->macros[0]->value);
        self::assertSame(5, $host->checkOptions->macros[0]->id?->value);
    }

    public function testRewritingOnlyAPasswordSavesTheHostAndLogsAChange(): void
    {
        $this->addPoller(1);
        $this->vault->vaultEnabled = true;
        $this->seedHost(10, macros: [
            new HostMacro(new HostMacroName('pwd'), 'secret::vault::monitoring/hosts/host-uuid::_HOSTPWD', isPassword: true, id: new HostMacroId(5)),
        ]);

        ($this->handler)($this->command(10, macroChanges: [
            new HostMacroChange(new HostMacroName('pwd'), 'new-secret', isPassword: true, id: new HostMacroId(5)),
        ]));

        // The reference stays the same, but the macro holds a new secret: like the SNMP community, it is a change.
        self::assertCount(1, $this->hostRepository->updatedHosts);
        /** @var list<HostUpdated> $events */
        $events = $this->eventBus->getDispatchedEvents(HostUpdated::class);
        self::assertCount(1, $events);
        self::assertTrue($events[0]->loggable);
    }

    public function testTurningAPasswordIntoAPlainMacroLeavesTheVaultUntouched(): void
    {
        $this->addPoller(1);
        $this->vault->vaultEnabled = true;
        $this->seedHost(
            10,
            snmpCommunity: new SnmpCommunity('secret::vault::monitoring/hosts/host-uuid::_HOSTSNMPCOMMUNITY'),
            macros: [new HostMacro(new HostMacroName('pwd'), 'secret::vault::monitoring/hosts/host-uuid::_HOSTPWD', isPassword: true, id: new HostMacroId(5))],
        );

        try {
            ($this->handler)($this->command(10, snmpCommunity: 'public', macroChanges: [
                new HostMacroChange(new HostMacroName('pwd'), 'now-visible', isPassword: false, id: new HostMacroId(5)),
            ]));
            self::fail('A password macro turned into a plain one must be rejected.');
        } catch (HostMacroPasswordUnmaskedException) {
        }

        self::assertSame([], $this->vault->writeManyCalls);
        self::assertSame([], $this->hostRepository->updatedHosts);
    }

    public function testAnEmptyPasswordIsStoredWithoutReachingTheVault(): void
    {
        // R8: an empty password is an explicit value, nothing to vault.
        $this->addPoller(1);
        $this->vault->vaultEnabled = true;
        $this->seedHost(10);

        $host = ($this->handler)($this->command(10, macroChanges: [
            new HostMacroChange(new HostMacroName('pwd'), '', isPassword: true),
        ]));

        self::assertSame('', $host->checkOptions->macros[0]->value);
        self::assertSame([], $this->vault->writeManyCalls);
    }

    public function testItRejectsKeepingTheStoredValueOfAMacroThatIsNotAPassword(): void
    {
        // A null value only keeps the value of a stored password: a plain macro's value is echoed back.
        $this->addPoller(1);
        $this->seedHost(10, macros: [new HostMacro(new HostMacroName('plain'), 'v', isPassword: false, id: new HostMacroId(5))]);

        $this->expectException(HostMacroValueRequiredException::class);

        ($this->handler)($this->command(10, macroChanges: [
            new HostMacroChange(new HostMacroName('plain'), null, isPassword: true, id: new HostMacroId(5)),
        ]));
    }

    public function testACheckCommandMacroIsResolvedByNameWhateverIdIsSent(): void
    {
        // Command macro ids are unstable (rewritten on every command save): a stale one is no error.
        $this->addPoller(1);
        $this->commandRepository->commands[9] = new Command(
            new CommandId(9),
            new CommandName('check_it'),
            CommandTypeEnum::Check,
            new CommandLine('$USER1$/check -a $_HOSTFROMCOMMAND$'),
            isShellEnabled: false,
            isActivated: true,
            isFromMonitoringConnector: false,
            connector: null,
            comment: null,
        );
        $this->seedHost(10);

        $host = ($this->handler)($this->command(10, checkOptions: new CheckOptions(new CommandId(9)), macroChanges: [
            new HostMacroChange(new HostMacroName('fromcommand'), 'set', isPassword: false, id: new HostMacroId(999), parent: HostMacroParentEnum::Command),
        ]));

        self::assertCount(1, $host->checkOptions->macros);
        self::assertTrue($host->checkOptions->macros[0]->isDirect());
        self::assertSame('set', $host->checkOptions->macros[0]->value);
    }

    /**
     * @return iterable<string, array{string, bool, bool}>
     */
    public static function checkCommands(): iterable
    {
        yield 'Centreon Monitoring Agent command' => ['OS-Linux-Centreon-Monitoring-Agent-Cpu', true, true];

        yield 'plain command' => ['check_ping', true, false];

        yield 'agent name on an unlocked command' => ['OS-Linux-Centreon-Monitoring-Agent-Cpu', false, false];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('checkCommands')]
    public function testACentreonMonitoringAgentCommandForcesTheFreshness(string $commandName, bool $locked, bool $forced): void
    {
        $this->addPoller(1);
        $this->commandRepository->commands[9] = new Command(
            new CommandId(9),
            new CommandName($commandName),
            CommandTypeEnum::Check,
            new CommandLine('$USER1$/check'),
            isShellEnabled: false,
            isActivated: true,
            isFromMonitoringConnector: $locked,
            connector: null,
            comment: null,
        );
        $this->seedHost(10);

        $host = ($this->handler)($this->command(
            10,
            checkOptions: new CheckOptions(new CommandId(9)),
            dataProcessing: new DataProcessing(checkFreshness: TriStateEnum::False, freshnessThreshold: 30),
        ));

        self::assertSame($forced ? TriStateEnum::True : TriStateEnum::False, $host->dataProcessing->checkFreshness);
        self::assertSame($forced ? DataProcessing::CENTREON_MONITORING_AGENT_FRESHNESS_THRESHOLD : 30, $host->dataProcessing->freshnessThreshold);
    }

    public function testResendingTheStoredNotificationsIsANoOp(): void
    {
        $this->addPoller(1);
        $this->seedHost(10, notifications: $this->notifications([NotificationOptionEnum::Down, NotificationOptionEnum::Recovery], contactIds: [3, 4]));

        // Same block, options and contacts in another order.
        ($this->handler)($this->command(10, notifications: $this->notifications([NotificationOptionEnum::Recovery, NotificationOptionEnum::Down], contactIds: [4, 3])));

        self::assertTrue($this->eventBus->shouldNotHaveDispatched(HostUpdated::class));
    }

    public function testANotificationChangeIsLogged(): void
    {
        $this->addPoller(1);
        $this->seedHost(10, notifications: $this->notifications([NotificationOptionEnum::Down]));

        ($this->handler)($this->command(10, notifications: $this->notifications([NotificationOptionEnum::Recovery])));

        /** @var list<HostUpdated> $events */
        $events = $this->eventBus->getDispatchedEvents(HostUpdated::class);
        self::assertCount(1, $events);
        self::assertTrue($events[0]->loggable);
    }

    public function testAnUpdateWithoutNotificationsLeavesTheStoredOnesOutOfTheComparison(): void
    {
        // Cloud: a PUT never carries the block, the stored one is not a change to report.
        $this->addPoller(1);
        $this->seedHost(10, notifications: $this->notifications([NotificationOptionEnum::Down], contactIds: [3]));

        ($this->handler)($this->command(10, notifications: null));

        self::assertTrue($this->eventBus->shouldNotHaveDispatched(HostUpdated::class));
    }

    public function testAMacroChangeIsLogged(): void
    {
        $this->addPoller(1);
        $this->seedHost(10, macros: [new HostMacro(new HostMacroName('m'), 'v1', isPassword: false, id: new HostMacroId(5))]);

        ($this->handler)($this->command(10, macroChanges: [
            new HostMacroChange(new HostMacroName('m'), 'v2', isPassword: false, id: new HostMacroId(5)),
        ]));

        /** @var list<HostUpdated> $events */
        $events = $this->eventBus->getDispatchedEvents(HostUpdated::class);
        self::assertCount(1, $events);
        self::assertTrue($events[0]->loggable);
    }

    public function testANotificationContactChangeIsLogged(): void
    {
        $this->addPoller(1);
        $this->seedHost(10, notifications: $this->notifications([NotificationOptionEnum::Down], contactIds: [3]));

        ($this->handler)($this->command(10, notifications: $this->notifications([NotificationOptionEnum::Down], contactIds: [3, 4])));

        /** @var list<HostUpdated> $events */
        $events = $this->eventBus->getDispatchedEvents(HostUpdated::class);
        self::assertCount(1, $events);
        self::assertTrue($events[0]->loggable);
    }

    public function testItDeploysServicesWhenTemplatesArePresent(): void
    {
        $this->addPoller(1);
        $this->hostTemplateRepository->hostTemplates[7] = new HostTemplate(new HostTemplateId(7), new HostTemplateName('generic-host'));
        $this->seedHost(10);

        ($this->handler)($this->command(10, templateIds: new Collection([new HostTemplateId(7)], HostTemplateId::class)));

        self::assertTrue($this->eventBus->shouldHaveDispatched(HostServicesDeploymentRequested::class));
    }

    public function testTheServicesDeploymentIsRequestedForTheActingUser(): void
    {
        $this->addPoller(1);
        $this->hostTemplateRepository->hostTemplates[7] = new HostTemplate(new HostTemplateId(7), new HostTemplateName('generic-host'));
        $this->seedHost(10);
        $actor = TestActingUsers::unrestricted(9);

        ($this->handler)($this->command(10, templateIds: new Collection([new HostTemplateId(7)], HostTemplateId::class), actor: $actor));

        /** @var list<HostServicesDeploymentRequested> $requests */
        $requests = $this->eventBus->getDispatchedEvents(HostServicesDeploymentRequested::class);
        self::assertCount(1, $requests);
        self::assertSame(10, $requests[0]->hostId->value);
        self::assertSame($actor, $requests[0]->actor);
    }

    /**
     * @return iterable<string, array{list<int>, list<int>, bool}>
     */
    public static function noDeploymentProvider(): iterable
    {
        yield 'unchanged host with the flag on' => [[7], [7], true];

        yield 'flag off' => [[], [7], false];

        yield 'no template left' => [[7], [], true];
    }

    /**
     * @param list<int> $storedTemplateIds
     * @param list<int> $submittedTemplateIds
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('noDeploymentProvider')]
    public function testItRequestsNoDeploymentWhenNothingIsSavedOrNotAsked(
        array $storedTemplateIds,
        array $submittedTemplateIds,
        bool $deployServicesFromTemplates,
    ): void {
        $this->addPoller(1);
        $this->hostTemplateRepository->hostTemplates[7] = new HostTemplate(new HostTemplateId(7), new HostTemplateName('generic-host'));
        $this->seedHost(10, templateIds: $this->templateIdCollection($storedTemplateIds));

        ($this->handler)($this->command(
            10,
            templateIds: $this->templateIdCollection($submittedTemplateIds),
            deployServicesFromTemplates: $deployServicesFromTemplates,
        ));

        self::assertTrue($this->eventBus->shouldNotHaveDispatched(HostServicesDeploymentRequested::class));
    }

    public function testItReportsAnUnknownTemplateSubmittedTwiceOnce(): void
    {
        $this->addPoller(1);
        $this->seedHost(10);

        try {
            ($this->handler)($this->command(10, templateIds: new Collection([new HostTemplateId(404), new HostTemplateId(404)], HostTemplateId::class)));
            self::fail('An unknown template must be rejected.');
        } catch (HostTemplateNotFoundException $e) {
            self::assertSame(['templateIds' => [404]], $e->criteria);
        }
    }

    public function testItRequestsTheCleanupOfTheServicesOfARemovedTemplate(): void
    {
        $this->addPoller(1);
        $this->hostTemplateRepository->hostTemplates[7] = new HostTemplate(new HostTemplateId(7), new HostTemplateName('generic-host'));
        $this->hostTemplateRepository->hostTemplates[8] = new HostTemplate(new HostTemplateId(8), new HostTemplateName('linux-host'));
        $this->seedHost(10, templateIds: new Collection([new HostTemplateId(7)], HostTemplateId::class));

        ($this->handler)($this->command(10, templateIds: new Collection([new HostTemplateId(8)], HostTemplateId::class)));

        /** @var list<HostTemplateServicesCleanupRequested> $events */
        $events = $this->eventBus->getDispatchedEvents(HostTemplateServicesCleanupRequested::class);
        self::assertCount(1, $events);
        self::assertSame(10, $events[0]->hostId->value);
        self::assertSame(7, $events[0]->previousTemplateIds->toArray()[0]->value);
        self::assertSame(8, $events[0]->templateIds->toArray()[0]->value);
    }

    public function testItRequestsNoCleanupWhenNoTemplateIsRemoved(): void
    {
        $this->addPoller(1);
        $this->hostTemplateRepository->hostTemplates[7] = new HostTemplate(new HostTemplateId(7), new HostTemplateName('generic-host'));
        $this->hostTemplateRepository->hostTemplates[8] = new HostTemplate(new HostTemplateId(8), new HostTemplateName('linux-host'));
        $this->seedHost(10, templateIds: new Collection([new HostTemplateId(7)], HostTemplateId::class));

        ($this->handler)($this->command(10, templateIds: new Collection([new HostTemplateId(7), new HostTemplateId(8)], HostTemplateId::class)));

        self::assertTrue($this->eventBus->shouldNotHaveDispatched(HostTemplateServicesCleanupRequested::class));
    }

    public function testTheCleanupIsRequestedBeforeTheDeployment(): void
    {
        $this->addPoller(1);
        $this->hostTemplateRepository->hostTemplates[7] = new HostTemplate(new HostTemplateId(7), new HostTemplateName('generic-host'));
        $this->hostTemplateRepository->hostTemplates[8] = new HostTemplate(new HostTemplateId(8), new HostTemplateName('linux-host'));
        $this->seedHost(10, templateIds: new Collection([new HostTemplateId(7)], HostTemplateId::class));

        ($this->handler)($this->command(10, templateIds: new Collection([new HostTemplateId(8)], HostTemplateId::class)));

        $requests = array_values(array_filter(
            $this->eventBus->getDispatchedEventClasses(),
            static fn (string $class): bool => in_array($class, [HostTemplateServicesCleanupRequested::class, HostServicesDeploymentRequested::class], true),
        ));
        self::assertSame([HostTemplateServicesCleanupRequested::class, HostServicesDeploymentRequested::class], $requests);
    }

    public function testItPreservesOutOfScopeHostGroupsForARestrictedActor(): void
    {
        $this->addPoller(1);
        // Group 1 is visible to the actor; group 2 belongs to a scope they cannot see.
        $this->hostGroupRepository->hostGroups[1] = new HostGroup(new HostGroupId(1), new HostGroupName('grp-visible'));
        $this->resourceAccessRepository->hostGroupScope = AccessScope::restrictedTo(HostGroupId::class, [new HostGroupId(1)]);
        $this->seedHost(10, hostGroupIds: new Collection([new HostGroupId(1), new HostGroupId(2)], HostGroupId::class));

        // The actor resends only the group they can see, as a GET -> PUT round trip would.
        ($this->handler)($this->command(
            10,
            hostGroupIds: new Collection([new HostGroupId(1)], HostGroupId::class),
            actor: TestActingUsers::restricted(42),
        ));

        $groupIds = array_map(
            static fn (HostGroupId $id): int => $id->value,
            $this->hostRepository->findOne(new HostId(10), TestActingUsers::unrestricted())?->hostGroupIds->toArray() ?? [],
        );
        sort($groupIds);
        // The out-of-scope group 2 is preserved rather than wiped.
        self::assertSame([1, 2], $groupIds);
    }

    public function testItPreservesAnOutOfScopeSeverityForARestrictedActor(): void
    {
        $this->addPoller(1);
        // The actor can access only severity 1; the host carries the out-of-scope severity 2.
        $this->resourceAccessRepository->hostSeverityScope = AccessScope::restrictedTo(HostSeverityId::class, [new HostSeverityId(1)]);
        $this->seedHost(10, severityId: new HostSeverityId(2));

        // The actor sends no severity: they cannot see the stored one, so it must not be cleared.
        $host = ($this->handler)($this->command(10, actor: TestActingUsers::restricted(42)));

        self::assertSame(2, $host->severityId?->value);
        self::assertSame([], $this->hostRepository->updatedHosts);
    }

    /**
     * The extra severities legacy may have left are dropped whatever the actor may see; the main one (the
     * one read) is kept when the actor cannot see it.
     */
    public function testItKeepsAnOutOfScopeMainSeverityAndDropsTheExtraOnes(): void
    {
        $this->addPoller(1);
        $this->resourceAccessRepository->hostSeverityScope = AccessScope::restrictedTo(HostSeverityId::class, [new HostSeverityId(1)]);
        $this->seedHost(10, severityId: new HostSeverityId(2));
        $this->hostRepository->storedSeverityIds[10] = [2, 3];

        $host = ($this->handler)($this->command(10, actor: TestActingUsers::restricted(42)));

        self::assertSame(2, $host->severityId?->value);
        self::assertSame([$host], $this->hostRepository->updatedHosts);
    }

    /**
     * A host holding several severities (legacy) keeps only one after an update, even when the one resent is
     * the one it already shows.
     */
    public function testResendingTheSeverityOfAHostHoldingSeveralIsAWrite(): void
    {
        $this->addPoller(1);
        $this->hostSeverityRepository->hostSeverities[1] = new HostSeverityName('Critical');
        $this->seedHost(10, severityId: new HostSeverityId(1));
        $this->hostRepository->storedSeverityIds[10] = [1, 2];

        $host = ($this->handler)($this->command(10, severityId: new HostSeverityId(1)));

        self::assertSame(1, $host->severityId?->value);
        self::assertSame([$host], $this->hostRepository->updatedHosts);
        // The severity the host keeps is the one already logged: dropping the extra ones is not a change to log.
        /** @var list<HostUpdated> $events */
        $events = $this->eventBus->getDispatchedEvents(HostUpdated::class);
        self::assertCount(1, $events);
        self::assertFalse($events[0]->loggable);
    }

    /**
     * Only the severity the host shows is protected: hidden extra ones are legacy leftovers, dropped as well.
     */
    public function testClearingTheShownSeverityAlsoDropsAHiddenExtraOne(): void
    {
        $this->addPoller(1);
        $this->resourceAccessRepository->hostSeverityScope = AccessScope::restrictedTo(HostSeverityId::class, [new HostSeverityId(1)]);
        $this->seedHost(10, severityId: new HostSeverityId(1));
        $this->hostRepository->storedSeverityIds[10] = [1, 2];

        $host = ($this->handler)($this->command(10, actor: TestActingUsers::restricted(42)));

        self::assertNull($host->severityId);
        self::assertSame([$host], $this->hostRepository->updatedHosts);
    }

    public function testItPreservesOutOfScopeParentAndChildHostsForARestrictedActor(): void
    {
        $this->addPoller(1);
        foreach ([20, 21, 30, 31] as $relatedId) {
            $this->seedHost($relatedId, name: 'related-' . $relatedId);
        }
        // The host and its relations 20 and 30 are visible to the actor; 21 and 31 belong to a scope they cannot see.
        $this->resourceAccessRepository->accessibleHostIds = new Collection([new HostId(10), new HostId(20), new HostId(30)], HostId::class);
        $this->seedHost(
            10,
            parentHostIds: new Collection([new HostId(20), new HostId(21)], HostId::class),
            childHostIds: new Collection([new HostId(30), new HostId(31)], HostId::class),
        );

        // The actor resends only the relations they can see, as a GET -> PUT round trip would.
        $host = ($this->handler)($this->command(
            10,
            actor: TestActingUsers::restricted(42),
            parentHostIds: new Collection([new HostId(20)], HostId::class),
            childHostIds: new Collection([new HostId(30)], HostId::class),
        ));

        self::assertSame([20, 21], $this->sortedIds($host->parentHostIds));
        self::assertSame([30, 31], $this->sortedIds($host->childHostIds));
    }

    public function testItPreservesOutOfScopeNotificationContactsForARestrictedActor(): void
    {
        $this->addPoller(1);
        // Contact 1 and contact group 5 are visible to the actor; contact 2 and group 6 are not.
        $this->resourceAccessRepository->accessibleContactIds = new Collection([new NotificationContactId(1)], NotificationContactId::class);
        $this->resourceAccessRepository->accessibleContactGroupIds = new Collection([new ContactGroupId(5)], ContactGroupId::class);
        $this->seedHost(10, notifications: $this->notifications([NotificationOptionEnum::Down], [1, 2], [5, 6]));

        // The actor drops every contact they can see: only those are removed.
        $host = ($this->handler)($this->command(
            10,
            actor: TestActingUsers::restricted(42),
            notifications: $this->notifications([NotificationOptionEnum::Down]),
        ));

        self::assertSame([2], $this->sortedIds($host->notifications->contactIds ?? new Collection([], NotificationContactId::class)));
        self::assertSame([6], $this->sortedIds($host->notifications->contactGroupIds ?? new Collection([], ContactGroupId::class)));
    }

    public function testItReplacesTheRelatedHostsAndContactsWholesaleForAnUnrestrictedActor(): void
    {
        $this->addPoller(1);
        $this->seedHost(20, name: 'related-20');
        $this->seedHost(21, name: 'related-21');
        $this->seedHost(
            10,
            notifications: $this->notifications([NotificationOptionEnum::Down], [1, 2], [5, 6]),
            parentHostIds: new Collection([new HostId(20), new HostId(21)], HostId::class),
        );

        // An unrestricted actor sees everything, so whatever is left out is removed.
        $host = ($this->handler)($this->command(
            10,
            notifications: $this->notifications([NotificationOptionEnum::Down], [1]),
            parentHostIds: new Collection([new HostId(20)], HostId::class),
        ));

        self::assertSame([20], $this->sortedIds($host->parentHostIds));
        self::assertSame([1], $this->sortedIds($host->notifications->contactIds ?? new Collection([], NotificationContactId::class)));
        self::assertSame([], $this->sortedIds($host->notifications->contactGroupIds ?? new Collection([], ContactGroupId::class)));
    }

    public function testARestrictedActorCannotLinkAParentHostOutsideTheirScope(): void
    {
        $this->addPoller(1);
        $this->seedHost(20, name: 'hidden-parent');
        // Host 20 exists but is out of the actor's scope: it reads as not found, like an unknown one.
        $this->resourceAccessRepository->accessibleHostIds = new Collection([new HostId(10)], HostId::class);
        $this->seedHost(10);

        $this->expectException(HostNotFoundException::class);

        ($this->handler)($this->command(
            10,
            actor: TestActingUsers::restricted(42),
            parentHostIds: new Collection([new HostId(20)], HostId::class),
        ));
    }

    public function testItRejectsACycleClosedThroughAPreservedRelation(): void
    {
        $this->addPoller(1);
        // 20 is a child of 21, the actor can see 20 but not 21.
        $this->seedHost(21, name: 'related-21');
        $this->seedHost(20, name: 'related-20', parentHostIds: new Collection([new HostId(21)], HostId::class));
        $this->resourceAccessRepository->accessibleHostIds = new Collection([new HostId(10), new HostId(20)], HostId::class);
        $this->seedHost(10, childHostIds: new Collection([new HostId(21)], HostId::class));

        // Making 20 a parent of host 10 closes 10 -> 21 -> 20 -> 10 through the preserved child 21.
        $this->expectException(CircularHostRelationException::class);

        ($this->handler)($this->command(
            10,
            actor: TestActingUsers::restricted(42),
            parentHostIds: new Collection([new HostId(20)], HostId::class),
        ));
    }

    public function testARelationChangeIsLogged(): void
    {
        $this->addPoller(1);
        $this->hostGroupRepository->hostGroups[1] = new HostGroup(new HostGroupId(1), new HostGroupName('g1'));
        $this->hostGroupRepository->hostGroups[2] = new HostGroup(new HostGroupId(2), new HostGroupName('g2'));
        $this->seedHost(10, hostGroupIds: new Collection([new HostGroupId(1)], HostGroupId::class));

        ($this->handler)($this->command(
            10,
            hostGroupIds: new Collection([new HostGroupId(1), new HostGroupId(2)], HostGroupId::class),
        ));

        /** @var list<HostUpdated> $events */
        $events = $this->eventBus->getDispatchedEvents(HostUpdated::class);
        self::assertCount(1, $events);
        self::assertTrue($events[0]->loggable);
    }

    /**
     * A disable that comes with a relation change writes both lines: the disable and the change.
     */
    public function testADisableWithARelationChangeIsLoggedTwice(): void
    {
        $this->addPoller(1);
        $this->hostGroupRepository->hostGroups[1] = new HostGroup(new HostGroupId(1), new HostGroupName('g1'));
        $this->hostGroupRepository->hostGroups[2] = new HostGroup(new HostGroupId(2), new HostGroupName('g2'));
        $this->seedHost(10, activated: true, hostGroupIds: new Collection([new HostGroupId(1)], HostGroupId::class));

        ($this->handler)($this->command(
            10,
            activated: false,
            hostGroupIds: new Collection([new HostGroupId(1), new HostGroupId(2)], HostGroupId::class),
        ));

        self::assertTrue($this->eventBus->shouldHaveDispatched(HostDisabled::class));
        /** @var list<HostUpdated> $events */
        $events = $this->eventBus->getDispatchedEvents(HostUpdated::class);
        self::assertCount(1, $events);
        self::assertTrue($events[0]->loggable);
    }

    public function testItFiresALoggableUpdateWhenALoggedFieldChanges(): void
    {
        $this->addPoller(1);
        $this->seedHost(10, name: 'server-old');

        ($this->handler)($this->command(10, name: 'server-new'));

        /** @var list<HostUpdated> $events */
        $events = $this->eventBus->getDispatchedEvents(HostUpdated::class);
        self::assertCount(1, $events);
        self::assertTrue($events[0]->loggable);
    }

    public function testItFiresNoUpdateEventWhenNothingChanges(): void
    {
        $this->addPoller(1);
        $this->seedHost(10);

        ($this->handler)($this->command(10));

        self::assertSame([], $this->eventBus->getDispatchedEvents(HostUpdated::class));
        // Nothing changed, so nothing is written either.
        self::assertSame([], $this->hostRepository->updatedHosts);
        self::assertSame([], $this->hostRepository->relationsReplacedHosts);
    }

    public function testItDoesNotPreserveWhenTheActorIsUnrestricted(): void
    {
        $this->addPoller(1);
        $this->hostGroupRepository->hostGroups[1] = new HostGroup(new HostGroupId(1), new HostGroupName('grp'));
        $this->seedHost(10, hostGroupIds: new Collection([new HostGroupId(1), new HostGroupId(2)], HostGroupId::class));

        // An unrestricted actor replaces the groups wholesale — nothing is preserved.
        ($this->handler)($this->command(
            10,
            hostGroupIds: new Collection([new HostGroupId(1)], HostGroupId::class),
        ));

        $groupIds = array_map(
            static fn (HostGroupId $id): int => $id->value,
            $this->hostRepository->findOne(new HostId(10), TestActingUsers::unrestricted())?->hostGroupIds->toArray() ?? [],
        );
        self::assertSame([1], $groupIds);
    }

    public function testItKeepsATemplateTheLicenseNoLongerAllows(): void
    {
        $this->addPoller(1);
        $this->hostTemplateRepository->hostTemplates[7] = new HostTemplate(new HostTemplateId(7), new HostTemplateName('connector'));
        $templateIds = new Collection([new HostTemplateId(7)], HostTemplateId::class);
        $this->seedHost(10, templateIds: $templateIds);
        $this->hostTemplateRepository->monitoringConnectorTemplateIds = [7];

        $host = ($this->handler)($this->command(10, name: 'renamed', templateIds: $templateIds));

        self::assertSame('renamed', $host->name->value);
        self::assertSame([7], array_map(static fn (HostTemplateId $id): int => $id->value, $host->templateIds->toArray()));
    }

    public function testItRejectsAddingATemplateTheLicenseNoLongerAllows(): void
    {
        $this->addPoller(1);
        foreach ([7, 8] as $id) {
            $this->hostTemplateRepository->hostTemplates[$id] = new HostTemplate(new HostTemplateId($id), new HostTemplateName('connector-' . $id));
        }
        $this->seedHost(10, templateIds: new Collection([new HostTemplateId(7)], HostTemplateId::class));
        $this->hostTemplateRepository->monitoringConnectorTemplateIds = [7, 8];

        try {
            ($this->handler)($this->command(10, templateIds: new Collection([new HostTemplateId(7), new HostTemplateId(8)], HostTemplateId::class)));
            self::fail('A template the license no longer allows must not be added.');
        } catch (UnlicensedHostTemplatesException $exception) {
            self::assertSame(['templateIds' => [8]], $exception->criteria);
        }
    }

    /**
     * @param ?Collection<HostTemplateId> $templateIds
     * @param ?Collection<HostGroupId> $hostGroupIds
     * @param list<HostMacroChange> $macroChanges
     * @param ?Collection<HostId> $parentHostIds
     * @param ?Collection<HostId> $childHostIds
     */
    private function command(
        int $id,
        int $pollerId = 1,
        string $name = 'server-01',
        bool $activated = true,
        ?string $snmpCommunity = null,
        ?Collection $templateIds = null,
        CheckOptions $checkOptions = new CheckOptions(null),
        ?Collection $hostGroupIds = null,
        ?HostSeverityId $severityId = null,
        ActingUser $actor = new ActingUser(new UserId(1), unrestrictedResourceAccess: true),
        array $macroChanges = [],
        ?Notifications $notifications = null,
        DataProcessing $dataProcessing = new DataProcessing(),
        ?Collection $parentHostIds = null,
        ?Collection $childHostIds = null,
        bool $deployServicesFromTemplates = true,
    ): UpdateHostCommand {
        return new UpdateHostCommand(
            id: new HostId($id),
            name: new HostName($name),
            address: new HostAddress('127.0.0.1'),
            pollerId: new PollerId($pollerId),
            activated: $activated,
            hostGroupIds: $hostGroupIds ?? new Collection([], HostGroupId::class),
            actor: $actor,
            templateIds: $templateIds ?? new Collection([], HostTemplateId::class),
            snmpCommunity: $snmpCommunity,
            severityId: $severityId,
            checkOptions: $checkOptions,
            notifications: $notifications,
            macroChanges: $macroChanges,
            dataProcessing: $dataProcessing,
            parentHostIds: $parentHostIds ?? new Collection([], HostId::class),
            childHostIds: $childHostIds ?? new Collection([], HostId::class),
            deployServicesFromTemplates: $deployServicesFromTemplates,
        );
    }

    /**
     * @param ?Collection<HostGroupId> $hostGroupIds
     * @param list<HostMacro> $macros the host's stored direct macros
     * @param ?Collection<HostTemplateId> $templateIds
     * @param ?Collection<HostId> $parentHostIds
     * @param ?Collection<HostId> $childHostIds
     */
    private function seedHost(
        int $id,
        int $pollerId = 1,
        string $name = 'server-01',
        bool $activated = true,
        ?SnmpCommunity $snmpCommunity = null,
        ?Collection $hostGroupIds = null,
        ?HostSeverityId $severityId = null,
        array $macros = [],
        ?Collection $templateIds = null,
        ?Notifications $notifications = null,
        ?Collection $parentHostIds = null,
        ?Collection $childHostIds = null,
    ): Host {
        $host = new Host(
            id: null,
            name: new HostName($name),
            alias: null,
            address: new HostAddress('127.0.0.1'),
            activated: $activated,
            pollerId: new PollerId($pollerId),
            templateIds: $templateIds ?? new Collection([], HostTemplateId::class),
            hostGroupIds: $hostGroupIds ?? new Collection([], HostGroupId::class),
            severityId: $severityId,
            snmpCommunity: $snmpCommunity,
            checkOptions: new CheckOptions(null, [], $macros),
            notifications: $notifications,
            parentHostIds: $parentHostIds ?? new Collection([], HostId::class),
            childHostIds: $childHostIds ?? new Collection([], HostId::class),
        );

        return $this->hostRepository->seed($host, $id);
    }

    /**
     * @param list<int> $ids
     *
     * @return Collection<HostTemplateId>
     */
    private function templateIdCollection(array $ids): Collection
    {
        return new Collection(array_map(static fn (int $id): HostTemplateId => new HostTemplateId($id), $ids), HostTemplateId::class);
    }

    /**
     * @param list<NotificationOptionEnum> $options
     * @param list<int> $contactIds
     * @param list<int> $contactGroupIds
     */
    private function notifications(array $options, array $contactIds = [], array $contactGroupIds = []): Notifications
    {
        return new Notifications(
            enabled: TriStateEnum::True,
            contactIds: new Collection(
                array_map(static fn (int $id): NotificationContactId => new NotificationContactId($id), $contactIds),
                NotificationContactId::class,
            ),
            contactGroupIds: new Collection(
                array_map(static fn (int $id): ContactGroupId => new ContactGroupId($id), $contactGroupIds),
                ContactGroupId::class,
            ),
            options: $options,
            interval: 30,
        );
    }

    /**
     * @param Collection<covariant AggregateRootId> $ids
     *
     * @return list<int>
     */
    private function sortedIds(Collection $ids): array
    {
        $values = array_map(static fn (AggregateRootId $id): int => $id->value, array_values($ids->toArray()));
        sort($values);

        return $values;
    }

    private function addPoller(int $id): void
    {
        $poller = new Poller(
            id: null,
            name: new PollerName('Central'),
            address: new PollerAddress('127.0.0.1'),
            isCentral: true,
            isDefault: true,
            isActivated: true,
            pollerType: PollerTypeEnum::VM,
            uid: new PollerUid(123456789012345),
            globalMacros: new Collection([], GlobalMacro::class),
            gorgoneConfiguration: new GorgoneConfiguration(),
            engineInformation: new EngineInformation(),
            brokerInformation: new BrokerInformation(),
            connectorConfiguration: new ConnectorConfiguration(),
            trapConfiguration: new TrapConfiguration(),
            pollerCommands: new Collection([], PollerCommand::class),
        );

        $reflection = new \ReflectionProperty(AggregateRoot::class, 'id');
        $reflection->setAccessible(true);
        $reflection->setValue($poller, new PollerId($id));

        $this->pollerRepository->pollers[$id] = $poller;
    }
}
