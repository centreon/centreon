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

use App\MonitoringConfiguration\Application\Command\DuplicateServiceCommand;
use App\MonitoringConfiguration\Application\Command\DuplicateServiceCommandHandler;
use App\MonitoringConfiguration\Application\Service\HostLicenseLimit;
use App\MonitoringConfiguration\Application\Service\ServiceTemplateLicenseGuard;
use App\MonitoringConfiguration\Application\Service\UnlicensedServiceTemplates;
use App\MonitoringConfiguration\Domain\Aggregate\Command\CommandId;
use App\MonitoringConfiguration\Domain\Aggregate\ContactGroup\ContactGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaId;
use App\MonitoringConfiguration\Domain\Aggregate\NotificationContact\NotificationContactId;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\Service;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceCheckOptions;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceDataProcessing;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceExtendedInformations;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceMacro;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceMacroId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceMacroName;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceName;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceNotifications;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceSchedulingOptions;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceCategory\ServiceCategoryId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceSeverity\ServiceSeverityId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplate\ServiceTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\Trap\TrapId;
use App\MonitoringConfiguration\Domain\Event\ServiceCreated;
use App\MonitoringConfiguration\Domain\Event\ServiceDuplicated;
use App\MonitoringConfiguration\Domain\Exception\DuplicatedServiceNameTooLongException;
use App\MonitoringConfiguration\Domain\Exception\ServiceAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\ServiceNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\UnlicensedServiceTemplatesException;
use App\MonitoringConfiguration\Domain\Exception\VaultWriteFailedException;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Application\Vault\VaultCredentialReader;
use App\Shared\Application\Vault\VaultCredentialWriter;
use App\Shared\Domain\Aggregate\TriStateEnum;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Vault\VaultPathEnum;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeHostRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeModuleRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeServiceTemplateRepository;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;
use Tests\App\Shared\Double\EventBusSpy;
use Tests\App\Shared\Double\FakeVault;

final class DuplicateServiceCommandHandlerTest extends TestCase
{
    private const SOURCE_ID = 1;
    private const HOST_ID = 5;
    private const OTHER_HOST_ID = 6;
    private const ACTOR_ID = 42;

    private FakeServiceRepository $repository;

    private FakeResourceAccessRepository $resourceAccessRepository;

    private FakeVault $vault;

    private FakeServiceTemplateRepository $serviceTemplateRepository;

    private EventBusSpy $eventBus;

    /** @var list<int> */
    private array $seededIds = [];

    protected function setUp(): void
    {
        $this->repository = new FakeServiceRepository();
        $this->resourceAccessRepository = new FakeResourceAccessRepository();
        $this->vault = new FakeVault();
        $this->vault->vaultEnabled = false;

        $this->serviceTemplateRepository = new FakeServiceTemplateRepository();
        $this->eventBus = new EventBusSpy();
    }

    public function testThrowsNotFoundWhenTheSourceIsMissingOrNotVisible(): void
    {
        $this->seedSource();
        $this->repository->outOfRestrictedScopeIds = [self::SOURCE_ID];

        foreach ([[99, TestActingUsers::unrestricted(self::ACTOR_ID)], [self::SOURCE_ID, TestActingUsers::restricted(self::ACTOR_ID)]] as [$id, $actor]) {
            try {
                $this->duplicate($id, $actor);
                self::fail("Service {$id} must read as not found.");
            } catch (ServiceNotFoundException $exception) {
                self::assertSame('One or more services do not exist.', $exception->getMessage());
                self::assertSame(['id' => [$id]], $exception->criteria);
            }
        }

        self::assertSame([], $this->copies());
    }

    public function testTheCopyTakesTheFirstFreeSuffixOnTheSourceHost(): void
    {
        $this->seedSource();
        $this->seedService(2, 'Ping_1');
        // Compared case-insensitively, whatever the activation.
        $this->seedService(3, 'PING_2', activated: false);
        // A name on another host does not take the suffix.
        $this->seedService(4, 'Ping_3', hostId: self::OTHER_HOST_ID);

        $this->duplicate(actor: TestActingUsers::restricted(self::ACTOR_ID));

        self::assertSame(['Ping_3'], $this->copyNames());
    }

    public function testThrowsConflictWhenEveryCandidateNameIsTaken(): void
    {
        $this->vault->vaultEnabled = true;
        $this->seedSource(macros: [$this->vaultedMacro('PASSWORD', 'src-uuid')]);
        $this->repository->forceNameUsed = true;

        $this->expectException(ServiceAlreadyExistsException::class);

        try {
            $this->duplicate();
        } finally {
            self::assertSame([], $this->copies());
            self::assertSame([], $this->vault->writeManyCalls);
        }
    }

    public function testASuffixReachingTheMaximumLengthStillFits(): void
    {
        $name = str_repeat('a', ServiceName::MAX_LENGTH - 2);
        $this->seedSource(name: $name);

        $this->duplicate();

        self::assertSame([$name . '_1'], $this->copyNames());
    }

    public function testATooLongNameFailsBeforeAnyVaultWrite(): void
    {
        $this->vault->vaultEnabled = true;
        $this->seedSource(name: str_repeat('a', ServiceName::MAX_LENGTH - 1), macros: [$this->vaultedMacro('PASSWORD', 'src-uuid')]);

        $this->expectException(DuplicatedServiceNameTooLongException::class);

        try {
            $this->duplicate();
        } finally {
            self::assertSame([], $this->copies());
            self::assertSame([], $this->vault->writeManyCalls);
        }
    }

    public function testAFreeSuffixThatNoLongerFitsIsTooLongRatherThanAConflict(): void
    {
        $name = str_repeat('a', ServiceName::MAX_LENGTH - 2);
        $this->seedSource(name: $name);
        foreach (range(1, 9) as $index) {
            $this->seedService(1 + $index, $name . '_' . $index);
        }

        $this->expectException(DuplicatedServiceNameTooLongException::class);

        try {
            $this->duplicate();
        } finally {
            self::assertSame([], $this->copies());
        }
    }

    public function testRefusesASourceWhoseTemplateTheLicenseNoLongerAllows(): void
    {
        $this->vault->vaultEnabled = true;
        $this->seedSource(templateId: 30, macros: [$this->vaultedMacro('PASSWORD', 'src-uuid')]);
        $this->serviceTemplateRepository->monitoringConnectorTemplateIds = [30];
        // Checked before the name: a refused template wins over a conflict.
        $this->repository->forceNameUsed = true;

        try {
            $this->duplicate();
            self::fail('A service whose template the license no longer allows must not be duplicated.');
        } catch (UnlicensedServiceTemplatesException $exception) {
            self::assertSame(['serviceTemplateId' => 30], $exception->criteria);
        }

        self::assertSame([], $this->copies());
        self::assertSame([], $this->vault->writeManyCalls);
    }

    public function testTheCopyIsWrittenOnTheSourceHostWithEveryField(): void
    {
        $source = $this->seedSource(activated: false);

        $this->duplicate();

        $copy = $this->onlyCopy();
        self::assertNotSame(self::SOURCE_ID, $copy->id()->value);
        self::assertSame('Ping_1', $copy->name->value);
        self::assertSame([self::HOST_ID, true, 3, false], [$copy->hostId->value, $copy->hostActivated, $copy->hostPollerId?->value, $copy->activated]);
        self::assertSame($source->templateId, $copy->templateId);
        self::assertSame($source->checkOptions->checkCommandId, $copy->checkOptions->checkCommandId);
        self::assertSame($source->checkOptions->args, $copy->checkOptions->args);
        self::assertSame($source->schedulingOptions, $copy->schedulingOptions);
        self::assertSame($source->notifications, $copy->notifications);
        self::assertSame($source->dataProcessing, $copy->dataProcessing);
        self::assertSame($source->extendedInformations, $copy->extendedInformations);
        self::assertSame($source->graphTemplateId, $copy->graphTemplateId);
        self::assertSame($source->severityId, $copy->severityId);
        self::assertSame($source->serviceGroupIds, $copy->serviceGroupIds);
        self::assertSame($source->categoryIds, $copy->categoryIds);
        self::assertSame($source->trapIds, $copy->trapIds);
    }

    public function testARestrictedActorCopiesEveryRelationOfTheSource(): void
    {
        $source = $this->seedSource();

        $this->duplicate(actor: TestActingUsers::restricted(self::ACTOR_ID));

        $copy = $this->onlyCopy();
        \assert($copy->notifications instanceof ServiceNotifications);
        self::assertSame([21], $this->idValues($copy->notifications->contactIds));
        self::assertSame([31], $this->idValues($copy->notifications->contactGroupIds));
        self::assertSame([10], $this->idValues($copy->serviceGroupIds));
        self::assertSame([11], $this->idValues($copy->categoryIds));
        self::assertSame([12], $this->idValues($copy->trapIds));
        self::assertSame(6, $copy->severityId?->value);
        self::assertSame($source->notifications, $copy->notifications);
    }

    public function testTheCopyCarriesTheSourceMacrosInOrderWithoutIdsNorDescription(): void
    {
        $this->seedSource(macros: [
            new ServiceMacro(new ServiceMacroName('PORT'), '80', isPassword: false, description: 'the port', id: new ServiceMacroId(7)),
            new ServiceMacro(new ServiceMacroName('EMPTY'), '', isPassword: true, id: new ServiceMacroId(8)),
            new ServiceMacro(new ServiceMacroName('ALPHA'), 'a', isPassword: false, id: new ServiceMacroId(9)),
        ]);

        $this->duplicate();

        self::assertSame(
            [['PORT', '80', false, null, null], ['EMPTY', '', true, null, null], ['ALPHA', 'a', false, null, null]],
            array_map(
                static fn (ServiceMacro $macro): array => [$macro->name->value, $macro->value, $macro->isPassword, $macro->description, $macro->id],
                $this->onlyCopy()->checkOptions->macros,
            ),
        );
    }

    public function testVaultedPasswordsPointToOneNewEntryAndPlaintextIsKept(): void
    {
        $this->vault->vaultEnabled = true;
        $this->seedSource(macros: [
            $this->vaultedMacro('FIRST', 'src-uuid'),
            new ServiceMacro(new ServiceMacroName('PLAIN'), 'plain-secret', isPassword: true),
            $this->vaultedMacro('SECOND', 'src-uuid'),
        ]);
        $this->vault->resolved[$this->reference('src-uuid', 'FIRST')] = 'secret-1';
        $this->vault->resolved[$this->reference('src-uuid', 'SECOND')] = 'secret-2';

        $this->duplicate();

        self::assertSame(
            [[
                'customPath' => VaultPathEnum::MonitoringServices->value,
                'secrets' => ['_SERVICEFIRST' => 'secret-1', '_SERVICESECOND' => 'secret-2'],
                'uuid' => null,
                'deletes' => [],
            ]],
            $this->vault->writeManyCalls,
        );
        self::assertSame(
            [$this->reference('new-uuid', 'FIRST'), 'plain-secret', $this->reference('new-uuid', 'SECOND')],
            $this->copyMacroValues(),
        );
        self::assertSame($this->reference('src-uuid', 'FIRST'), $this->repository->services[self::SOURCE_ID]->checkOptions->macros[0]->value);
    }

    public function testWithTheVaultOffTheValuesAreCopiedAsIs(): void
    {
        $this->seedSource(macros: [
            $this->vaultedMacro('PASSWORD', 'src-uuid'),
            new ServiceMacro(new ServiceMacroName('PLAIN'), 's3cr3t', isPassword: true),
        ]);

        $this->duplicate();

        self::assertSame([$this->reference('src-uuid', 'PASSWORD'), 's3cr3t'], $this->copyMacroValues());
        self::assertSame([], $this->vault->writeManyCalls);
    }

    public function testAVaultFailureFailsBeforeAnyWrite(): void
    {
        $this->vault->vaultEnabled = true;
        $this->seedSource(macros: [$this->vaultedMacro('PASSWORD', 'src-uuid')]);
        $this->vault->resolved[$this->reference('src-uuid', 'PASSWORD')] = 's3cr3t';

        foreach (['resolveThrows' => 'Unable to resolve vault credential', 'writeThrows' => 'Unable to write vault credential'] as $failure => $cause) {
            $this->vault->resolveThrows = $failure === 'resolveThrows';
            $this->vault->writeThrows = $failure === 'writeThrows';

            $exception = $this->duplicateFailing();

            self::assertInstanceOf(VaultWriteFailedException::class, $exception);
            self::assertSame(
                'Service 1 was not duplicated: its credentials could not be read from or written to the vault.',
                $exception->getMessage(),
            );
            self::assertSame($cause, $exception->getPrevious()?->getMessage());
        }

        self::assertSame([], $this->copies());
        self::assertSame([], $this->resourceAccessRepository->grantedServiceAccess);
        self::assertSame([], $this->eventBus->getDispatchedEventClasses());
        self::assertSame([], $this->vault->bestEffortDeleteCalls);
    }

    public function testTheMintedEntryIsPurgedWhenPersistenceFails(): void
    {
        $this->vault->vaultEnabled = true;
        $this->seedSource(macros: [$this->vaultedMacro('PASSWORD', 'src-uuid')]);
        $this->vault->resolved[$this->reference('src-uuid', 'PASSWORD')] = 's3cr3t';
        $cause = new \RuntimeException('Unable to write the service');
        $this->repository->addThrows = $cause;

        self::assertSame($cause, $this->duplicateFailing());
        self::assertSame(
            [[
                'customPath' => VaultPathEnum::MonitoringServices->value,
                'uuid' => 'new-uuid',
                'logContext' => ['source_service_id' => self::SOURCE_ID],
            ]],
            $this->vault->bestEffortDeleteCalls,
        );
        self::assertSame([], $this->vault->deleteCalls);
        self::assertSame([], $this->eventBus->getDispatchedEventClasses());
    }

    public function testTheMintedEntryIsPurgedWhenTheFirstVaultedPasswordResolvesEmpty(): void
    {
        $this->vault->vaultEnabled = true;
        $this->seedSource(macros: [$this->vaultedMacro('EMPTY', 'src-uuid'), $this->vaultedMacro('PASSWORD', 'src-uuid')]);
        $this->vault->resolved[$this->reference('src-uuid', 'EMPTY')] = '';
        $this->vault->resolved[$this->reference('src-uuid', 'PASSWORD')] = 's3cr3t';
        $this->repository->addThrows = new \RuntimeException('Unable to write the service');

        $this->duplicateFailing();

        self::assertSame(['new-uuid'], array_column($this->vault->bestEffortDeleteCalls, 'uuid'));
    }

    public function testFiresServiceDuplicatedOnceForTheActor(): void
    {
        $this->seedSource();

        $this->duplicate(actor: TestActingUsers::restricted(self::ACTOR_ID));

        $events = $this->eventBus->getDispatchedEvents(ServiceDuplicated::class);
        self::assertCount(1, $events);
        self::assertSame($this->onlyCopy(), $events[0]->aggregate);
        self::assertSame(self::ACTOR_ID, $events[0]->creatorId);
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(ServiceCreated::class));
    }

    public function testTheGroupsGrantedTheSourceAreGrantedTheCopy(): void
    {
        $this->seedSource();
        $this->resourceAccessRepository->grantedPairs[self::SOURCE_ID] = [self::HOST_ID => [7, 3], self::OTHER_HOST_ID => [9]];

        $this->duplicate();

        self::assertSame(
            [['hostId' => self::HOST_ID, 'serviceId' => $this->onlyCopy()->id()->value, 'accessGroupIds' => [3, 7]]],
            $this->resourceAccessRepository->grantedServiceAccess,
        );
    }

    private function duplicate(int $id = self::SOURCE_ID, ?ActingUser $actor = null): void
    {
        // Without the license services, the license host limit is reached.
        $limit = new HostLicenseLimit(new FakeModuleRepository(), new FakeHostRepository());

        (new DuplicateServiceCommandHandler(
            $this->repository,
            $this->resourceAccessRepository,
            $this->vault,
            new VaultCredentialReader($this->vault),
            new VaultCredentialWriter($this->vault),
            new ServiceTemplateLicenseGuard(new UnlicensedServiceTemplates($limit, $this->serviceTemplateRepository)),
            $this->eventBus,
        ))(new DuplicateServiceCommand(new ServiceId($id), $actor ?? TestActingUsers::unrestricted(self::ACTOR_ID)));
    }

    private function duplicateFailing(): \Throwable
    {
        try {
            $this->duplicate();
        } catch (\Throwable $exception) {
            return $exception;
        }

        self::fail('The duplication was expected to fail.');
    }

    /**
     * @param list<ServiceMacro> $macros
     */
    private function seedSource(?int $templateId = 7, bool $activated = true, array $macros = [], string $name = 'Ping'): Service
    {
        $source = new Service(
            id: new ServiceId(self::SOURCE_ID),
            name: new ServiceName($name),
            hostId: new HostId(self::HOST_ID),
            hostActivated: true,
            hostPollerId: new PollerId(3),
            activated: $activated,
            templateId: $templateId !== null ? new ServiceTemplateId($templateId) : null,
            checkOptions: new ServiceCheckOptions(new CommandId(2), ['80'], $macros),
            schedulingOptions: new ServiceSchedulingOptions(normalCheckInterval: 5, retryCheckInterval: 1),
            notifications: new ServiceNotifications(
                TriStateEnum::True,
                new Collection([new NotificationContactId(21)], NotificationContactId::class),
                new Collection([new ContactGroupId(31)], ContactGroupId::class),
            ),
            dataProcessing: new ServiceDataProcessing(obsessOverService: TriStateEnum::False),
            extendedInformations: new ServiceExtendedInformations(iconId: new MediaId(8)),
            graphTemplateId: new GraphTemplateId(4),
            severityId: new ServiceSeverityId(6),
            serviceGroupIds: new Collection([new ServiceGroupId(10)], ServiceGroupId::class),
            categoryIds: new Collection([new ServiceCategoryId(11)], ServiceCategoryId::class),
            trapIds: new Collection([new TrapId(12)], TrapId::class),
        );
        $this->repository->services[self::SOURCE_ID] = $source;
        $this->seededIds[] = self::SOURCE_ID;

        return $source;
    }

    private function seedService(int $id, string $name, int $hostId = self::HOST_ID, bool $activated = true): void
    {
        $this->repository->services[$id] = new Service(
            id: new ServiceId($id),
            name: new ServiceName($name),
            hostId: new HostId($hostId),
            hostActivated: true,
            hostPollerId: new PollerId(3),
            activated: $activated,
        );
        $this->seededIds[] = $id;
    }

    /**
     * @return list<Service> the services the duplication wrote
     */
    private function copies(): array
    {
        return array_values(array_filter(
            $this->repository->services,
            fn (Service $service): bool => ! in_array($service->id()->value, $this->seededIds, true),
        ));
    }

    private function onlyCopy(): Service
    {
        $copies = $this->copies();
        self::assertCount(1, $copies);

        return $copies[0];
    }

    /**
     * @return list<string>
     */
    private function copyNames(): array
    {
        return array_map(static fn (Service $copy): string => $copy->name->value, $this->copies());
    }

    /**
     * @return list<string>
     */
    private function copyMacroValues(): array
    {
        return array_map(static fn (ServiceMacro $macro): string => $macro->value, $this->onlyCopy()->checkOptions->macros);
    }

    /**
     * @param Collection<NotificationContactId>|Collection<ContactGroupId>|Collection<ServiceGroupId>|Collection<ServiceCategoryId>|Collection<TrapId> $ids
     *
     * @return list<int>
     */
    private function idValues(Collection $ids): array
    {
        return array_values(array_map(
            static fn (NotificationContactId|ContactGroupId|ServiceGroupId|ServiceCategoryId|TrapId $id): int => $id->value,
            $ids->toArray(),
        ));
    }

    private function vaultedMacro(string $name, string $uuid): ServiceMacro
    {
        return new ServiceMacro(new ServiceMacroName($name), $this->reference($uuid, $name), isPassword: true);
    }

    private function reference(string $uuid, string $name): string
    {
        return "secret::vault::monitoring/services/{$uuid}::_SERVICE{$name}";
    }
}
