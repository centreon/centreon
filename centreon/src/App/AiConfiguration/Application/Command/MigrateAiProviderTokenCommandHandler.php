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

namespace App\AiConfiguration\Application\Command;

use App\AiConfiguration\Domain\Exception\AiProviderNotFoundException;
use App\AiConfiguration\Domain\Exception\AiProviderWriteFailedException;
use App\AiConfiguration\Domain\Exception\StoredApiTokenInvalidException;
use App\AiConfiguration\Domain\Exception\VaultNotConfiguredException;
use App\AiConfiguration\Domain\Exception\VaultWriteFailedException;
use App\AiConfiguration\Domain\Model\AiProvider\AiProvider;
use App\AiConfiguration\Domain\Model\AiProvider\StoredApiToken;
use App\AiConfiguration\Domain\Repository\AiProviderRepository;
use App\AiConfiguration\Domain\Repository\AiProviderTokenStorageInterface;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\VaultInterface;

/**
 * Moves the plaintext API token of one provider, stored in the database while the vault was off, into
 * an entry of its own in the vault, as saving the provider would have written it. A provider with no
 * token, or whose token is already a vault reference, is left as is. A failure goes up and rolls back
 * the transaction of this provider only.
 */
#[AsCommandHandler]
final readonly class MigrateAiProviderTokenCommandHandler
{
    public function __construct(
        private VaultInterface $vault,
        private AiProviderRepository $repository,
        private AiProviderTokenStorageInterface $tokenStorage,
    ) {
    }

    /**
     * @throws VaultNotConfiguredException
     * @throws AiProviderNotFoundException
     * @throws StoredApiTokenInvalidException when the stored value is not a valid token
     * @throws VaultWriteFailedException
     * @throws AiProviderWriteFailedException
     *
     * @return int how many tokens moved
     */
    public function __invoke(MigrateAiProviderTokenCommand $command): int
    {
        if (! $this->vault->isEnabled()) {
            throw new VaultNotConfiguredException();
        }

        $aiProvider = $this->repository->getByIdForUpdate($command->aiProviderId);
        $apiToken = $aiProvider->apiToken();
        if (! $apiToken instanceof StoredApiToken || $apiToken->isVaultReference()) {
            return 0;
        }

        try {
            $plainToken = $apiToken->plainToken();
        } catch (\InvalidArgumentException) {
            // a guard, should ApiToken gain a rule StoredApiToken lacks
            throw new StoredApiTokenInvalidException();
        }

        // written first: a vault that fails saves nothing
        try {
            $stored = $this->tokenStorage->persist($plainToken);
        } catch (\Throwable $exception) {
            throw VaultWriteFailedException::forMigration($command->aiProviderId, $exception);
        }
        // the storage checks the vault again, and may hand the plain token back
        if (! $stored->isVaultReference()) {
            throw VaultWriteFailedException::forMigration(
                $command->aiProviderId,
                new \LogicException('The token storage did not write to the vault.'),
            );
        }

        try {
            $this->save($aiProvider, $stored);
        } catch (\Throwable $exception) {
            // nothing references the written entry
            $this->tokenStorage->discard($stored, $command->aiProviderId);

            throw $exception;
        }

        // a commit failing after this returns leaves the new entry orphaned: the row is still plaintext
        return 1;
    }

    private function save(AiProvider $aiProvider, StoredApiToken $stored): void
    {
        $aiProvider->replaceStoredToken($stored);
        $this->repository->update($aiProvider);
    }
}
