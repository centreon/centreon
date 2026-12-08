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

namespace App\MonitoringConfiguration\Application\Command;

use App\MonitoringConfiguration\Application\Service\ServiceTemplateLicenseGuard;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\Service;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceCheckOptions;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceMacro;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceName;
use App\MonitoringConfiguration\Domain\Event\ServiceDuplicated;
use App\MonitoringConfiguration\Domain\Exception\DuplicatedServiceNameTooLongException;
use App\MonitoringConfiguration\Domain\Exception\ServiceAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\ServiceNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\UnlicensedServiceTemplatesException;
use App\MonitoringConfiguration\Domain\Exception\VaultWriteFailedException;
use App\MonitoringConfiguration\Domain\Repository\ServiceRepository;
use App\Security\Domain\Repository\ResourceAccessRepository;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Application\Vault\VaultCredentialReader;
use App\Shared\Application\Vault\VaultCredentialWriter;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Event\EventBus;
use App\Shared\Domain\Vault\VaultCredentials;
use App\Shared\Domain\Vault\VaultPathEnum;
use App\Shared\Domain\VaultInterface;

/**
 * Copies a service onto its own host under the first free `_<n>` name, its vaulted passwords re-minted into a new
 * vault entry, and gives the copy the real-time access the source has there.
 */
#[AsCommandHandler]
final readonly class DuplicateServiceCommandHandler
{
    /**
     * Legacy bounds a duplication run to fewer than 1000 copies (DB-Func.php multipleServiceInDB); the same ceiling
     * bounds the `_<n>` suffixes tried.
     */
    private const MAX_NAME_ATTEMPTS = 999;

    public function __construct(
        private ServiceRepository $repository,
        private ResourceAccessRepository $resourceAccessRepository,
        private VaultInterface $vault,
        private VaultCredentialReader $vaultReader,
        private VaultCredentialWriter $vaultWriter,
        private ServiceTemplateLicenseGuard $templateLicenseGuard,
        private EventBus $eventBus,
    ) {
    }

    /**
     * @throws ServiceNotFoundException
     * @throws UnlicensedServiceTemplatesException
     * @throws DuplicatedServiceNameTooLongException
     * @throws ServiceAlreadyExistsException
     * @throws VaultWriteFailedException
     */
    public function __invoke(DuplicateServiceCommand $command): void
    {
        $source = $this->repository->findOne($command->serviceId, $command->actor);
        if (! $source instanceof Service) {
            throw new ServiceNotFoundException([$command->serviceId->value], 'id');
        }

        // The license and the name are checked before the vault is written, so a refusal leaves no entry behind.
        $this->templateLicenseGuard->assertLicensed($source->templateId);
        $name = $this->generateAvailableName($source);

        $newReferences = $this->reMintSecrets($source);
        $mintedVaultUuid = $this->mintedVaultUuid($newReferences);

        try {
            $copy = $source->duplicate($source->hostId, new ServiceCheckOptions(
                $source->checkOptions->checkCommandId,
                $source->checkOptions->args,
                $this->copyMacros($source, $newReferences),
            ), $name);
            $this->repository->add($copy);

            $this->resourceAccessRepository->grantServiceAccess(
                $copy->hostId,
                $copy->id(),
                $this->resourceAccessRepository->findAccessGroupIdsGrantingService(
                    $source->id(),
                    new Collection([$source->hostId], HostId::class),
                ),
            );

            $this->eventBus->fire(new ServiceDuplicated($copy, $command->actor->userId->value));
        } catch (\Throwable $exception) {
            // Configuration rows roll back with the transaction, the vault entry minted for the copy does not.
            // Real-time ACL rows granted above stay behind, harmless: they point to no service and centAcl drops them.
            if ($mintedVaultUuid !== null) {
                $this->vault->deleteBestEffort(
                    VaultPathEnum::MonitoringServices->value,
                    $mintedVaultUuid,
                    ['source_service_id' => $source->id()->value],
                );
            }

            throw $exception;
        }
    }

    /**
     * Unlike legacy, which silently skips a copy whose name is taken, an exhausted range is a conflict.
     *
     * @throws DuplicatedServiceNameTooLongException
     * @throws ServiceAlreadyExistsException
     */
    private function generateAvailableName(Service $source): ServiceName
    {
        for ($index = 1; $index <= self::MAX_NAME_ATTEMPTS; $index++) {
            $candidate = $source->name->value . '_' . $index;
            // The suffix only grows, so once a candidate is too long no later one fits.
            if (mb_strlen($candidate) > ServiceName::MAX_LENGTH) {
                throw new DuplicatedServiceNameTooLongException();
            }

            $candidateName = new ServiceName($candidate);
            if (! $this->repository->isNameUsedOnHost($candidateName, $source->hostId)) {
                return $candidateName;
            }
        }

        throw new ServiceAlreadyExistsException(['name' => $source->name->value]);
    }

    /**
     * The source's vaulted passwords written again into a new vault entry, by vault key, so the copy never shares a
     * path of its source. Empty with the vault off or nothing vaulted.
     *
     * @throws VaultWriteFailedException
     *
     * @return array<string, string>
     */
    private function reMintSecrets(Service $source): array
    {
        if (! $this->vault->isEnabled() || $source->getVaultUuid($this->vault) === null) {
            return [];
        }

        $credentials = VaultCredentials::empty();
        foreach ($source->checkOptions->macros as $macro) {
            if ($macro->isPassword && $this->vault->isVaultPath($macro->value)) {
                $credentials = $credentials->with(self::vaultKey($macro), $macro->value);
            }
        }

        try {
            return $this->vaultWriter->write(VaultPathEnum::MonitoringServices, $this->vaultReader->resolveAll($credentials));
        } catch (\Throwable $exception) {
            throw VaultWriteFailedException::forServiceCopy($source->id(), $exception);
        }
    }

    /**
     * A source password that resolves to an empty value is returned as is, with no entry behind it.
     *
     * @param array<string, string> $newReferences
     */
    private function mintedVaultUuid(array $newReferences): ?string
    {
        foreach ($newReferences as $reference) {
            if ($this->vault->isVaultPath($reference)) {
                return $this->vault->extractUuid($reference);
            }
        }

        return null;
    }

    /**
     * The source's own macros as new rows of the copy, in the source's order. Every password macro of a re-minted key
     * points to the new entry; any other value is copied as it is.
     *
     * @param array<string, string> $newReferences
     *
     * @return list<ServiceMacro>
     */
    private function copyMacros(Service $source, array $newReferences): array
    {
        return array_map(
            static fn (ServiceMacro $macro): ServiceMacro => $macro->copyWithoutIdentity(
                $macro->isPassword ? ($newReferences[self::vaultKey($macro)] ?? null) : null,
            ),
            $source->checkOptions->macros,
        );
    }

    /**
     * The vault key of a password macro, `_SERVICE<NAME>`, matching creation and legacy.
     */
    private static function vaultKey(ServiceMacro $macro): string
    {
        return '_SERVICE' . $macro->name->value;
    }
}
