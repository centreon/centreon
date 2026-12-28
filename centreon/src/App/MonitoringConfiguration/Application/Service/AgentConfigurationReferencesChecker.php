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

namespace App\MonitoringConfiguration\Application\Service;

use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AbstractConfigurationParameters;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationId;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationOnCentralException;
use App\MonitoringConfiguration\Domain\Exception\AgentTokenNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\HostNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\PollerAlreadyLinkedToAgentConfigurationException;
use App\MonitoringConfiguration\Domain\Exception\PollerNotFoundException;
use App\MonitoringConfiguration\Domain\Model\AgentConfiguration\AgentPoller;
use App\MonitoringConfiguration\Domain\Model\AgentConfiguration\AgentTokenReference;
use App\MonitoringConfiguration\Domain\Repository\AgentConfigurationRepository;
use App\MonitoringConfiguration\Domain\Repository\AgentTokenRepository;
use App\MonitoringConfiguration\Domain\Repository\HostRepository;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use Psr\Clock\ClockInterface;

/**
 * The resources an agent configuration refers to. The input runs these checks early, the command handler runs them
 * again as the authority.
 *
 * What the actor cannot access is reported like what does not exist, so a restricted actor cannot probe for it.
 */
final readonly class AgentConfigurationReferencesChecker
{
    public function __construct(
        private AgentConfigurationRepository $repository,
        private AgentTokenRepository $tokenRepository,
        private HostRepository $hostRepository,
        private AccessScopeResolver $accessScopes,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param Collection<PollerId> $pollerIds
     */
    public function assertPollersAccessible(Collection $pollerIds, ActingUser $actor): void
    {
        $existingIds = array_map(static fn (AgentPoller $poller): int => $poller->id->value, array_values($this->repository->findPollers($pollerIds)->toArray()));

        $missingIds = $this->accessScopes->pollers($actor)->missing($pollerIds, $existingIds);
        if ($missingIds !== []) {
            throw new PollerNotFoundException(['pollerIds' => $missingIds], 'One or more pollers do not exist.');
        }
    }

    /**
     * @param Collection<PollerId> $pollerIds
     * @param ?AgentConfigurationId $agentConfigurationId the configuration that keeps its own pollers, null for a new one
     */
    public function assertPollersFree(Collection $pollerIds, ?AgentConfigurationId $agentConfigurationId = null): void
    {
        $linkedIds = $this->repository->findLinkedPollerIds($pollerIds, $agentConfigurationId);
        if (count($linkedIds) > 0) {
            throw new PollerAlreadyLinkedToAgentConfigurationException(
                array_map(static fn (PollerId $id): int => $id->value, array_values($linkedIds->toArray())),
            );
        }
    }

    /**
     * @param Collection<PollerId> $pollerIds
     */
    public function assertNoCentral(Collection $pollerIds): void
    {
        foreach ($this->repository->findPollers($pollerIds) as $poller) {
            if ($poller->isCentral) {
                throw new AgentConfigurationOnCentralException();
            }
        }
    }

    /**
     * @param ?AbstractConfigurationParameters $stored the parameters being replaced: the hosts they already refer to are
     *                                                 kept, even those the actor cannot see
     */
    public function assertHostsAccessible(
        AbstractConfigurationParameters $parameters,
        ActingUser $actor,
        ?AbstractConfigurationParameters $stored = null,
    ): void {
        $keptIds = [];
        foreach ($stored?->hostIds() ?? [] as $hostId) {
            $keptIds[$hostId->value] = true;
        }

        $addedIds = new Collection(
            array_values(array_filter(
                $parameters->hostIds()->toArray(),
                static fn (HostId $hostId): bool => ! isset($keptIds[$hostId->value]),
            )),
            HostId::class,
        );
        if (count($addedIds) === 0) {
            return;
        }

        $missingIds = $this->accessScopes->hosts($actor, $addedIds)->missing(
            $addedIds,
            array_keys($this->hostRepository->findStoredNamesByIds($addedIds)),
        );
        if ($missingIds !== []) {
            throw new HostNotFoundException($missingIds, 'centreonAgent');
        }
    }

    /**
     * @param Collection<AgentTokenReference> $tokens
     * @param bool $mayUseEveryToken whether the actor may refer to a token someone else created
     */
    public function assertTokensUsable(Collection $tokens, ActingUser $actor, bool $mayUseEveryToken): void
    {
        if (count($tokens) === 0) {
            return;
        }

        $usableTokens = $this->tokenRepository->findUsable($tokens, $this->clock->now())->toArray();

        $unusableNames = [];
        foreach ($tokens as $token) {
            $isAllowed = $mayUseEveryToken || $token->creatorId->value === $actor->userId->value;
            if (! $isAllowed || ! array_any($usableTokens, $token->equals(...))) {
                $unusableNames[] = $token->name;
            }
        }

        if ($unusableNames !== []) {
            throw new AgentTokenNotFoundException($unusableNames, 'centreonAgent');
        }
    }
}
