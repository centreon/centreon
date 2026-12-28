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
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\CmaConfigurationParameters;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationOnCentralException;
use App\MonitoringConfiguration\Domain\Exception\AgentTokenNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\HiddenAgentHostsException;
use App\MonitoringConfiguration\Domain\Exception\HostNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\PollerAlreadyLinkedToAgentConfigurationException;
use App\MonitoringConfiguration\Domain\Exception\PollerNotFoundException;
use App\MonitoringConfiguration\Domain\Model\AgentConfiguration\AgentPoller;
use App\MonitoringConfiguration\Domain\Repository\AgentConfigurationRepository;
use App\MonitoringConfiguration\Domain\Repository\AgentTokenRepository;
use App\MonitoringConfiguration\Domain\Repository\HostRepository;
use App\MonitoringConfiguration\Domain\Service\AgentConfigurationScopeResolver;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Collection;
use Psr\Clock\ClockInterface;

/**
 * The resources an agent configuration refers to. What the actor cannot access is reported like what does not exist.
 */
final readonly class AgentConfigurationReferencesChecker
{
    public function __construct(
        private AgentConfigurationRepository $repository,
        private AgentTokenRepository $tokenRepository,
        private HostRepository $hostRepository,
        private AgentConfigurationScopeResolver $scopes,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param Collection<PollerId> $pollerIds
     */
    public function assertPollersAccessible(Collection $pollerIds, ActingUser $actor): void
    {
        $existingIds = array_map(static fn (AgentPoller $poller): int => $poller->id->value, array_values($this->repository->findPollers($pollerIds)->toArray()));

        $missingIds = $this->scopes->pollers($actor)->missing($pollerIds, $existingIds);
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
     * @param ?AbstractConfigurationParameters $stored the parameters being replaced: the hosts of theirs the actor can
     *                                                 access are accepted, even deleted since
     */
    public function assertHostsAccessible(
        AbstractConfigurationParameters $parameters,
        ActingUser $actor,
        ?AbstractConfigurationParameters $stored = null,
    ): void {
        $storedIds = $stored instanceof AbstractConfigurationParameters
            ? $this->scopes->hosts($actor, $stored)->filter($stored->hostIds())->toArray()
            : [];
        $addedIds = new Collection(
            array_values(array_udiff(
                $parameters->hostIds()->toArray(),
                $storedIds,
                static fn (HostId $one, HostId $other): int => $one->value <=> $other->value,
            )),
            HostId::class,
        );
        if (count($addedIds) === 0) {
            return;
        }

        $missingIds = $this->scopes->hosts($actor, $parameters)->missing(
            $addedIds,
            array_keys($this->hostRepository->findStoredNamesByIds($addedIds)),
        );
        if ($missingIds !== []) {
            throw new HostNotFoundException($missingIds, 'centreonAgent');
        }
    }

    /**
     * The parameters that replace the stored ones, with the hosts the actor cannot access put back as they are, unless
     * they were deleted.
     */
    public function keepHiddenHosts(
        AbstractConfigurationParameters $parameters,
        ActingUser $actor,
        AbstractConfigurationParameters $stored,
    ): AbstractConfigurationParameters {
        if (! $parameters instanceof CmaConfigurationParameters || ! $stored instanceof CmaConfigurationParameters) {
            return $parameters;
        }

        $hiddenHosts = $stored->hostsOutOf(
            $this->scopes->hosts($actor, $stored),
            array_keys($this->hostRepository->findStoredNamesByIds($stored->hostIds())),
        );
        if ($hiddenHosts === []) {
            return $parameters;
        }
        if (! $parameters->isPollerInitiated()) {
            throw HiddenAgentHostsException::forHosts(count($hiddenHosts));
        }

        return $parameters->withStoredHosts($hiddenHosts);
    }

    /**
     * @param bool $mayUseEveryToken whether the actor may refer to a token someone else created
     * @param ?AbstractConfigurationParameters $stored the parameters being replaced: the tokens they use are accepted where
     *                                                 they are, even expired or revoked since
     */
    public function assertTokensUsable(
        AbstractConfigurationParameters $parameters,
        ActingUser $actor,
        bool $mayUseEveryToken,
        ?AbstractConfigurationParameters $stored = null,
    ): void {
        $tokens = $parameters->newTokens($stored);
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
