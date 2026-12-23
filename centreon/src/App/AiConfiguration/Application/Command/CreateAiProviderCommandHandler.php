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

use App\AiConfiguration\Domain\Event\AiProviderCreated;
use App\AiConfiguration\Domain\Event\AiProviderUpdated;
use App\AiConfiguration\Domain\Exception\AiProviderActivationConflictException;
use App\AiConfiguration\Domain\Exception\AiProviderAlreadyExistsException;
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
final readonly class CreateAiProviderCommandHandler
{
    public function __construct(
        private AiProviderRepository $repository,
        private AiProviderTokenStorageInterface $tokenStorage,
        private EventBus $eventBus,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws AiProviderAlreadyExistsException
     * @throws AiProviderActivationConflictException when another provider was enabled concurrently
     * @throws AiProviderWriteFailedException
     * @throws InvalidAiProviderConfigurationException when the endpoint does not fit the type
     * @throws VaultWriteFailedException
     */
    public function __invoke(CreateAiProviderCommand $command): AiProvider
    {
        // locked unconditionally and before any plain read: countAll() decides later whether this provider is
        // enabled, and a locking read of a row changed since the read view opened fails with snapshot isolation
        $currentlyActivated = $this->repository->findActivatedForUpdate();

        if ($this->repository->findOneByName($command->name) instanceof AiProvider) {
            throw new AiProviderAlreadyExistsException(
                ['name' => $command->name->value],
                sprintf("An AI provider configuration with name '%s' already exists.", $command->name->value),
                409
            );
        }

        // The first configuration is always activated.
        $isActivated = $command->isActivated || $this->repository->countAll() === 0;

        // written before the configuration is saved, so that an unreachable vault saves nothing
        try {
            $apiToken = $command->apiToken instanceof ApiToken ? $this->tokenStorage->persist($command->apiToken) : null;
        } catch (\Throwable $exception) {
            throw VaultWriteFailedException::forCreation($exception);
        }

        try {
            $aiProvider = AiProvider::create(
                name: $command->name,
                type: $command->type,
                endpointUrl: $command->endpointUrl,
                apiToken: $apiToken,
                defaultModel: $command->defaultModel,
                fastModel: $command->fastModel,
                description: $command->description,
                isActivated: $isActivated,
                billing: $command->billing,
                defaultModelReasoning: $command->defaultModelReasoning,
                fastModelReasoning: $command->fastModelReasoning,
            );

            // at most one provider is activated: enabling this one disables the current one
            if ($isActivated && $currentlyActivated instanceof AiProvider) {
                $currentlyActivated->deactivate();
                $this->repository->update($currentlyActivated);
            }

            $this->repository->add($aiProvider);
        } catch (\Throwable $exception) {
            if ($apiToken instanceof StoredApiToken) {
                // nothing references the written token
                $this->tokenStorage->discard($apiToken, null);
            }

            throw $exception;
        }

        $this->eventBus->fire(new AiProviderCreated($aiProvider, $command->creatorId, $this->clock->now()));
        if ($isActivated && $currentlyActivated instanceof AiProvider) {
            $this->eventBus->fire(new AiProviderUpdated($currentlyActivated, $command->creatorId, $this->clock->now()));
        }

        return $aiProvider;
    }
}
