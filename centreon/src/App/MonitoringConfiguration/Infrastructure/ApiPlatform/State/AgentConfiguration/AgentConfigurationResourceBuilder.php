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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\AgentConfiguration;

use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfiguration;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\CmaConfigurationParameters;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\TelegrafConfigurationParameters;
use App\MonitoringConfiguration\Domain\Model\AgentConfiguration\AgentPoller;
use App\MonitoringConfiguration\Domain\Repository\AgentConfigurationRepository;
use App\MonitoringConfiguration\Domain\Repository\HostRepository;
use App\MonitoringConfiguration\Domain\Service\AgentConfigurationScopeResolver;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\AgentConfigurationResource;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\AgentHostOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\AgentPollerOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\AgentTokenOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\CentreonAgentConfigurationOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\TelegrafConfigurationOutput;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Names the pollers and the hosts of a configuration, and leaves out the hosts the actor cannot access.
 *
 * A value a former version stored in another type reads as null.
 */
final readonly class AgentConfigurationResourceBuilder
{
    /**
     * @param TransformerInterface<AgentPoller, AgentPollerOutput> $pollerTransformer
     */
    public function __construct(
        #[Autowire(service: AgentPollerOutputTransformer::class)]
        private TransformerInterface $pollerTransformer,
        private AgentConfigurationRepository $repository,
        private HostRepository $hostRepository,
        private AgentConfigurationScopeResolver $scopes,
    ) {
    }

    public function build(AgentConfiguration $agentConfiguration, ActingUser $actor): AgentConfigurationResource
    {
        $configuration = $agentConfiguration->configuration;

        return new AgentConfigurationResource(
            id: $agentConfiguration->id()->value,
            name: $agentConfiguration->name->value,
            type: $agentConfiguration->type,
            connectionMode: $agentConfiguration->connectionMode,
            pollers: array_map(
                $this->pollerTransformer->transform(...),
                array_values($this->repository->findPollers($agentConfiguration->pollerIds)->toArray()),
            ),
            telegraf: $configuration instanceof TelegrafConfigurationParameters ? $this->telegraf($configuration) : null,
            centreonAgent: $configuration instanceof CmaConfigurationParameters ? $this->centreonAgent($configuration, $actor) : null,
        );
    }

    private function telegraf(TelegrafConfigurationParameters $configuration): TelegrafConfigurationOutput
    {
        $parameters = $configuration->getData();

        return new TelegrafConfigurationOutput(
            confServerPort: $this->integer($parameters['conf_server_port'] ?? null),
            confCertificate: $this->text($parameters['conf_certificate'] ?? null),
            confPrivateKey: $this->text($parameters['conf_private_key'] ?? null),
            otelPublicCertificate: $this->text($parameters['otel_public_certificate'] ?? null),
            otelCaCertificate: $this->text($parameters['otel_ca_certificate'] ?? null),
            otelPrivateKey: $this->text($parameters['otel_private_key'] ?? null),
        );
    }

    private function centreonAgent(CmaConfigurationParameters $configuration, ActingUser $actor): CentreonAgentConfigurationOutput
    {
        $scope = $this->scopes->hosts($actor, $configuration);
        $hostNames = $this->hostRepository->findStoredNamesByIds($configuration->hostIds());

        $parameters = $configuration->getData();
        /** @var list<mixed> $tokens */
        $tokens = $parameters[CmaConfigurationParameters::PARAM_TOKENS] ?? [];

        return new CentreonAgentConfigurationOutput(
            agentInitiated: (bool) $parameters[CmaConfigurationParameters::PARAM_AGENT_INITIATED],
            pollerInitiated: $configuration->isPollerInitiated(),
            port: $this->integer($parameters[CmaConfigurationParameters::PARAM_PORT] ?? null),
            otelPublicCertificate: $this->text($parameters[CmaConfigurationParameters::PARAM_OTEL_PUBLIC_CERTIFICATE] ?? null),
            otelCaCertificate: $this->text($parameters[CmaConfigurationParameters::PARAM_OTEL_CA_CERTIFICATE] ?? null),
            otelPrivateKey: $this->text($parameters[CmaConfigurationParameters::PARAM_OTEL_PRIVATE_KEY] ?? null),
            tokens: array_values(array_filter(array_map($this->token(...), $tokens))),
            createHostAuto: (bool) ($parameters[CmaConfigurationParameters::PARAM_CREATE_HOST_AUTO] ?? false),
            hosts: array_map(
                fn (array $host): AgentHostOutput => $this->host($host, $hostNames),
                $configuration->hostsWithin($scope),
            ),
            hiddenHostsCount: count($configuration->hostsOutOf($scope, $this->hostRepository->findExistingIds($configuration->hostIds()))),
        );
    }

    /**
     * @param array<mixed> $host
     * @param array<int, string> $names
     */
    private function host(array $host, array $names): AgentHostOutput
    {
        $id = CmaConfigurationParameters::positiveInteger($host[CmaConfigurationParameters::HOST_ID] ?? null);

        return new AgentHostOutput(
            id: $id,
            name: $names[$id ?? 0] ?? null,
            address: $this->text($host[CmaConfigurationParameters::HOST_ADDRESS] ?? null),
            port: $this->integer($host[CmaConfigurationParameters::HOST_PORT] ?? null),
            token: $this->token($host[CmaConfigurationParameters::HOST_TOKEN] ?? null),
            pollerCaCertificate: $this->text($host[CmaConfigurationParameters::HOST_POLLER_CA_CERTIFICATE] ?? null),
            pollerCaName: $this->text($host[CmaConfigurationParameters::HOST_POLLER_CA_NAME] ?? null),
        );
    }

    /**
     * Null when nothing complete is stored.
     */
    private function token(mixed $token): ?AgentTokenOutput
    {
        if (! is_array($token)) {
            return null;
        }

        $name = $this->text($token[CmaConfigurationParameters::TOKEN_NAME] ?? null);
        $creatorId = CmaConfigurationParameters::positiveInteger($token[CmaConfigurationParameters::TOKEN_CREATOR_ID] ?? null);

        return $name !== null && $creatorId !== null ? new AgentTokenOutput($name, $creatorId) : null;
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private function integer(mixed $value): ?int
    {
        return is_int($value) || (is_string($value) && is_numeric($value)) ? (int) $value : null;
    }
}
