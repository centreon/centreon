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
use App\AiConfiguration\Domain\Exception\AiProviderActivationConflictException;
use App\AiConfiguration\Domain\Exception\AiProviderAlreadyExistsException;
use App\AiConfiguration\Domain\Exception\AiProviderCanNotBeUpdatedException;
use App\AiConfiguration\Domain\Exception\AiProviderNotFoundException;
use App\AiConfiguration\Domain\Exception\AiProviderWriteFailedException;
use App\AiConfiguration\Domain\Exception\InvalidAiProviderConfigurationException;
use App\AiConfiguration\Domain\Model\AiProvider\AiProvider;
use App\AiConfiguration\Domain\Model\AiProvider\ApiToken;
use App\AiConfiguration\Domain\Model\AiProvider\StoredApiToken;
use App\AiConfiguration\Domain\Repository\AiProviderRepository;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Event\EventBus;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class UpdateAiProviderCommandHandler
{
    public function __construct(
        private AiProviderRepository $repository,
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
     */
    public function __invoke(UpdateAiProviderCommand $command): AiProvider
    {
        $aiProvider = $this->repository->getById($command->id);
        // what the request leaves out keeps the value stored now, not the one read before the transaction
        $command = $command->mergedOver($aiProvider);
        $currentlyActivated = $command->isActivated && ! $aiProvider->isActivated()
            ? $this->repository->findActivated()
            : null;

        $sameName = $this->repository->findOneByName($command->name);
        if ($sameName instanceof AiProvider && $sameName->id()->value !== $aiProvider->id()->value) {
            throw new AiProviderAlreadyExistsException(
                ['name' => $command->name->value],
                sprintf("An AI provider configuration with name '%s' already exists.", $command->name->value),
                409
            );
        }

        $storedApiToken = $command->apiToken instanceof ApiToken ? StoredApiToken::plain($command->apiToken) : null;

        $this->applyChanges($aiProvider, $command, $storedApiToken, $currentlyActivated);

        $this->eventBus->fire(new AiProviderUpdated($aiProvider, $command->updatedBy, $this->clock->now()));
        if ($currentlyActivated instanceof AiProvider) {
            $this->eventBus->fire(new AiProviderUpdated($currentlyActivated, $command->updatedBy, $this->clock->now()));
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
        $aiProvider->changeModels($command->defaultModel, $command->fastModel);
        $aiProvider->describe($command->description);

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
