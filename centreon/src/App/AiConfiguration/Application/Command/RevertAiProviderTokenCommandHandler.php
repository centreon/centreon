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

use App\AiConfiguration\Domain\Event\AiProviderVaultPurgeRequested;
use App\AiConfiguration\Domain\Exception\AiProviderNotFoundException;
use App\AiConfiguration\Domain\Exception\AiProviderWriteFailedException;
use App\AiConfiguration\Domain\Exception\VaultEntryHoldsNoValidTokenException;
use App\AiConfiguration\Domain\Exception\VaultNotConfiguredException;
use App\AiConfiguration\Domain\Exception\VaultReferenceNamesNoValidEntryException;
use App\AiConfiguration\Domain\Llm\Exception\ApiTokenUnavailableException;
use App\AiConfiguration\Domain\Model\AiProvider\ApiToken;
use App\AiConfiguration\Domain\Model\AiProvider\StoredApiToken;
use App\AiConfiguration\Domain\Repository\AiProviderRepository;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Event\EventBus;
use App\Shared\Domain\VaultInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Moves the API token of one provider back from the vault into the database, before the vault is
 * turned off: the reference is replaced by the token, then, once committed, its vault entry is purged. A
 * provider with no token, or whose token is plaintext, is left as is. A reference that names no valid
 * entry, or an entry that can not be read or holds no valid token, fails that provider, which keeps its
 * reference.
 */
#[AsCommandHandler]
final readonly class RevertAiProviderTokenCommandHandler
{
    public function __construct(
        private VaultInterface $vault,
        private AiProviderRepository $repository,
        private EventBus $eventBus,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws VaultNotConfiguredException
     * @throws AiProviderNotFoundException
     * @throws ApiTokenUnavailableException when the token can not be read from the vault
     * @throws VaultReferenceNamesNoValidEntryException when the reference names no valid vault entry
     * @throws VaultEntryHoldsNoValidTokenException when the vault entry holds no valid token
     * @throws AiProviderWriteFailedException
     *
     * @return int how many tokens came back
     */
    public function __invoke(RevertAiProviderTokenCommand $command): int
    {
        if (! $this->vault->isEnabled()) {
            throw new VaultNotConfiguredException();
        }

        $aiProvider = $this->repository->getByIdForUpdate($command->aiProviderId);
        $apiToken = $aiProvider->apiToken();
        if (! $apiToken instanceof StoredApiToken || ! $apiToken->isVaultReference()) {
            return 0;
        }

        // a real UUID only, as VaultEntryUuid requires for the deletes (the Application layer can not use it)
        $uuid = $this->vault->extractUuid($apiToken->value);
        if ($uuid === null || ! Uuid::isValid($uuid)) {
            throw new VaultReferenceNamesNoValidEntryException();
        }

        try {
            $value = $this->vault->resolve($apiToken->value);
        } catch (\Throwable $exception) {
            throw ApiTokenUnavailableException::fromVault($exception);
        }

        try {
            $plainToken = new ApiToken($value);
        } catch (\InvalidArgumentException) {
            // not chained: the exception of a value holding a token must not carry it
            throw new VaultEntryHoldsNoValidTokenException();
        }

        $aiProvider->replaceStoredToken(StoredApiToken::plain($plainToken));
        $this->repository->update($aiProvider);

        // purged once the save is committed: an entry left behind by a failed purge is harmless
        $this->eventBus->fire(new AiProviderVaultPurgeRequested($apiToken, $command->aiProviderId, $this->clock->now()));

        return 1;
    }
}
