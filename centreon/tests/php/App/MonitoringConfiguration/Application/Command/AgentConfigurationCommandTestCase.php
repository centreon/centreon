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

use App\MonitoringConfiguration\Application\Service\AgentConfigurationReferencesChecker;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AbstractConfigurationParameters;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfiguration;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationName;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\CmaConfigurationParameters;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\ConnectionModeEnum;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\TelegrafConfigurationParameters;
use App\MonitoringConfiguration\Domain\Aggregate\Host\Host;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostAddress;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostName;
use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Model\AgentConfiguration\AgentTokenReference;
use App\MonitoringConfiguration\Domain\Service\AgentConfigurationScopeResolver;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeAgentConfigurationRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeAgentTokenRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeHostRepository;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessRepository;
use Tests\App\Shared\Double\EventBusSpy;

/**
 * Pollers 1 (central), 2, 3 and 4 exist, 4 is out of the scope of the restricted actor.
 */
abstract class AgentConfigurationCommandTestCase extends TestCase
{
    protected const CENTRAL = 1;
    protected const POLLER = 2;
    protected const OTHER_POLLER = 3;
    protected const HIDDEN_POLLER = 4;
    protected const ACTOR = 7;

    protected FakeResourceAccessRepository $resourceAccess;

    protected FakeAgentConfigurationRepository $repository;

    protected FakeAgentTokenRepository $tokenRepository;

    protected FakeHostRepository $hostRepository;

    protected EventBusSpy $eventBus;

    protected MockClock $clock;

    protected AgentConfigurationReferencesChecker $references;

    protected function setUp(): void
    {
        $this->resourceAccess = new FakeResourceAccessRepository();
        $this->resourceAccess->pollerScope = AccessScope::restrictedTo(
            PollerId::class,
            [new PollerId(self::CENTRAL), new PollerId(self::POLLER), new PollerId(self::OTHER_POLLER)],
        );
        $this->resourceAccess->activeAccessGroupIds = new Collection([new AccessGroupId(1)], AccessGroupId::class);

        $this->repository = new FakeAgentConfigurationRepository($this->resourceAccess);
        $this->repository->seedPoller(self::CENTRAL, isCentral: true);
        $this->repository->seedPoller(self::POLLER);
        $this->repository->seedPoller(self::OTHER_POLLER);
        $this->repository->seedPoller(self::HIDDEN_POLLER);

        $this->tokenRepository = new FakeAgentTokenRepository();
        $this->hostRepository = new FakeHostRepository($this->resourceAccess);
        $this->eventBus = new EventBusSpy();
        $this->clock = new MockClock('2026-01-02 03:04:05');
        $this->references = new AgentConfigurationReferencesChecker(
            $this->repository,
            $this->tokenRepository,
            $this->hostRepository,
            new AgentConfigurationScopeResolver(new AccessScopeResolver($this->resourceAccess)),
            $this->clock,
        );
    }

    protected function telegraf(int $port = 1443): TelegrafConfigurationParameters
    {
        return new TelegrafConfigurationParameters([
            'conf_server_port' => $port,
            'conf_certificate' => null,
            'conf_private_key' => null,
            'otel_public_certificate' => null,
            'otel_ca_certificate' => null,
            'otel_private_key' => null,
        ]);
    }

    /**
     * @param list<int> $hostIds
     */
    protected function centreonAgent(array $hostIds = [], ?AgentTokenReference $token = null, string $address = '10.0.0.1'): CmaConfigurationParameters
    {
        $token ??= $this->usableToken();
        $storedToken = ['name' => $token->name, 'creator_id' => $token->creatorId->value];

        return new CmaConfigurationParameters([
            'agent_initiated' => true,
            'poller_initiated' => $hostIds !== [],
            'port' => 4317,
            'otel_public_certificate' => null,
            'otel_ca_certificate' => null,
            'otel_private_key' => null,
            'tokens' => [$storedToken],
            'hosts' => array_map(
                static fn (int $id): array => [
                    'id' => $id,
                    'address' => $address,
                    'port' => 4317,
                    'poller_ca_certificate' => null,
                    'token' => $storedToken,
                ],
                $hostIds,
            ),
        ]);
    }

    protected function usableToken(string $name = 'token', int $creatorId = self::ACTOR): AgentTokenReference
    {
        $token = new AgentTokenReference($name, new UserId($creatorId));
        $this->tokenRepository->usableTokens[] = $token;

        return $token;
    }

    /**
     * @param list<int> $pollerIds
     */
    protected function seedAgentConfiguration(
        string $name = 'agents',
        array $pollerIds = [self::POLLER],
        ?AbstractConfigurationParameters $configuration = null,
    ): AgentConfiguration {
        $agentConfiguration = AgentConfiguration::create(
            new AgentConfigurationName($name),
            ConnectionModeEnum::SECURE,
            $configuration ?? $this->telegraf(),
            $this->pollerIds(...$pollerIds),
        );
        $this->repository->add($agentConfiguration);

        return $agentConfiguration;
    }

    /**
     * @return Collection<PollerId>
     */
    protected function pollerIds(int ...$ids): Collection
    {
        return new Collection(array_map(static fn (int $id): PollerId => new PollerId($id), array_values($ids)), PollerId::class);
    }

    /**
     * @param Collection<PollerId> $pollerIds
     *
     * @return list<int>
     */
    protected function values(Collection $pollerIds): array
    {
        return array_values(array_map(static fn (PollerId $id): int => $id->value, $pollerIds->toArray()));
    }

    protected function seedHost(int $id): void
    {
        $this->hostRepository->seed(new Host(
            id: null,
            name: new HostName("host-{$id}"),
            alias: null,
            address: new HostAddress('127.0.0.1'),
            activated: true,
            pollerId: new PollerId(self::POLLER),
            templateIds: new Collection([], HostTemplateId::class),
            hostGroupIds: new Collection([], HostGroupId::class),
        ), $id);
    }
}
