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

use App\AiConfiguration\Domain\Event\AiProviderUpdated;
use App\AiConfiguration\Domain\Event\AiProviderVaultPurgeRequested;
use App\AiConfiguration\Domain\Exception\AiProviderActivationConflictException;
use App\AiConfiguration\Domain\Exception\AiProviderAlreadyExistsException;
use App\AiConfiguration\Domain\Exception\AiProviderCanNotBeUpdatedException;
use App\AiConfiguration\Domain\Exception\AiProviderNotFoundException;
use App\AiConfiguration\Domain\Exception\AiProviderWriteFailedException;
use App\AiConfiguration\Domain\Exception\InvalidAiProviderConfigurationException;
use App\AiConfiguration\Domain\Exception\VaultWriteFailedException;
use App\AiConfiguration\Domain\Model\AiProvider\AiProvider;
use App\AiConfiguration\Domain\Model\AiProvider\ApiToken;
use App\AiConfiguration\Domain\Model\AiProvider\StoredApiToken;
use App\AiConfiguration\Domain\Repository\AiProviderRepository;
use App\AiConfiguration\Domain\Repository\AiProviderTokenStorageInterface;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Event\EventBus;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class UpdateAiProviderCommandHandler
{
    public function __construct(
        private AiProviderRepository $repository,
        private AiProviderTokenStorageInterface $tokenStorage,
        private EventBus $eventBus,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws AiProviderNotFoundException
     * @throws AiProviderAlreadyExistsException
     * @throws AiProviderCanNotBeUpdatedException
     * @throws AiProviderActivationConflictException when another provider was enabled concurrently
     * @throws AiProviderWriteFailedException
     * @throws InvalidAiProviderConfigurationException when the endpoint does not fit the type
     * @throws VaultWriteFailedException
     */
    public function __invoke(UpdateAiProviderCommand $command): AiProvider
    {
        // the locking reads come first: a plain read opens the read view, and a locking read of a row changed
        // since then fails on a database with snapshot isolation
        $aiProvider = $this->repository->getByIdForUpdate($command->id);
        // what the request leaves out keeps the value stored now, not the one read before the transaction
        $command = $command->mergedOver($aiProvider);
        $currentlyActivated = $command->isActivated && ! $aiProvider->isActivated()
            ? $this->repository->findActivatedForUpdate()
            : null;

        $sameName = $this->repository->findOneByName($command->name);
        if ($sameName instanceof AiProvider && $sameName->id()->value !== $aiProvider->id()->value) {
            throw new AiProviderAlreadyExistsException(
                ['name' => $command->name->value],
                sprintf("An AI provider configuration with name '%s' already exists.", $command->name->value),
                409
            );
        }

        $previousApiToken = $aiProvider->apiToken();
        $storedApiToken = null;
        if ($command->apiToken instanceof ApiToken) {
            // written before the configuration is saved, so that an unreachable vault saves nothing;
            // in an entry of its own, so that the token in use stays valid if the save fails
            try {
                $storedApiToken = $this->tokenStorage->persist($command->apiToken);
            } catch (\Throwable $exception) {
                throw VaultWriteFailedException::forUpdate($command->id, $exception);
            }
        }

        try {
            $this->applyChanges($aiProvider, $command, $storedApiToken, $currentlyActivated);
        } catch (\Throwable $exception) {
            if ($storedApiToken instanceof StoredApiToken) {
                // nothing references the written token
                $this->tokenStorage->discard($storedApiToken, $command->id);
            }

            throw $exception;
        }

        $this->eventBus->fire(new AiProviderUpdated($aiProvider, $command->updatedBy, $this->clock->now()));
        if ($currentlyActivated instanceof AiProvider) {
            $this->eventBus->fire(new AiProviderUpdated($currentlyActivated, $command->updatedBy, $this->clock->now()));
        }

        // replaced or removed: the entry of the previous token is purged once the save is committed
        if ($previousApiToken instanceof StoredApiToken
            && $previousApiToken->isVaultReference()
            && $aiProvider->apiToken()?->value !== $previousApiToken->value
        ) {
            $this->eventBus->fire(new AiProviderVaultPurgeRequested($previousApiToken, $command->id, $this->clock->now()));
        }

        return $aiProvider;
    }

    /**
     * @throws AiProviderCanNotBeUpdatedException
     * @throws InvalidAiProviderConfigurationException
     * @throws AiProviderAlreadyExistsException
     * @throws AiProviderActivationConflictException
     * @throws AiProviderWriteFailedException
     */
    private function applyChanges(
        AiProvider $aiProvider,
        UpdateAiProviderCommand $command,
        ?StoredApiToken $storedApiToken,
        ?AiProvider $currentlyActivated,
    ): void {
        // the stored token is never sent to another server than the one it was configured for
        $aiProvider->retarget($command->endpointUrl, $storedApiToken, $command->removeApiToken);
        $aiProvider->rename($command->name);
        $aiProvider->changeModels(
            $command->defaultModel,
            $command->fastModel,
            $command->defaultModelReasoning,
            $command->fastModelReasoning,
        );
        $aiProvider->describe($command->description);
        $aiProvider->changeBilling($command->billing);

        if ($command->isActivated && ! $aiProvider->isActivated()) {
            // at most one provider is activated: enabling this one disables the current one, once this one
            // is known to be usable
            $aiProvider->activate();
            $currentlyActivated?->deactivate();
        } elseif (! $command->isActivated && $aiProvider->isActivated()) {
            // disabling the activated provider is allowed: it turns AI features off
            $aiProvider->deactivate();
        }

        $this->repository->update(...array_filter([$aiProvider, $currentlyActivated]));
    }
}
