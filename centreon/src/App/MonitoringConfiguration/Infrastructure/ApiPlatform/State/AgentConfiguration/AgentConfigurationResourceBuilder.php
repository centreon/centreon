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
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\AgentConfigurationResource;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\AgentHostOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\AgentPollerOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\AgentTokenOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\CentreonAgentConfigurationOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\TelegrafConfigurationOutput;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Names the pollers and the hosts of a configuration.
 *
 * @phpstan-type TokenParameters = array{name: string, creator_id: int}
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
    ) {
    }

    public function build(AgentConfiguration $agentConfiguration): AgentConfigurationResource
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
            centreonAgent: $configuration instanceof CmaConfigurationParameters ? $this->centreonAgent($configuration) : null,
        );
    }

    private function telegraf(TelegrafConfigurationParameters $configuration): TelegrafConfigurationOutput
    {
        /**
         * @var array{
         *   conf_server_port: int,
         *   conf_certificate: ?string,
         *   conf_private_key: ?string,
         *   otel_public_certificate: ?string,
         *   otel_ca_certificate: ?string,
         *   otel_private_key: ?string,
         * } $parameters
         */
        $parameters = $configuration->getData();

        return new TelegrafConfigurationOutput(
            confServerPort: $parameters['conf_server_port'],
            confCertificate: $parameters['conf_certificate'],
            confPrivateKey: $parameters['conf_private_key'],
            otelPublicCertificate: $parameters['otel_public_certificate'],
            otelCaCertificate: $parameters['otel_ca_certificate'],
            otelPrivateKey: $parameters['otel_private_key'],
        );
    }

    /**
     * Reads as absent what a configuration stored by a former version does not hold.
     */
    private function centreonAgent(CmaConfigurationParameters $configuration): CentreonAgentConfigurationOutput
    {
        /**
         * @var array{
         *   agent_initiated: bool,
         *   poller_initiated: bool,
         *   port?: ?int,
         *   otel_public_certificate: ?string,
         *   otel_ca_certificate: ?string,
         *   otel_private_key: ?string,
         *   tokens?: list<TokenParameters>,
         *   create_host_auto?: bool,
         *   hosts: list<array{id: int, address: string, port: int, token?: ?TokenParameters, poller_ca_certificate: ?string, poller_ca_name?: ?string}>,
         * } $parameters
         */
        $parameters = $configuration->getData();
        $hostNames = $this->hostRepository->findStoredNamesByIds($configuration->hostIds());

        return new CentreonAgentConfigurationOutput(
            agentInitiated: $parameters['agent_initiated'],
            pollerInitiated: $parameters['poller_initiated'],
            port: $parameters['port'] ?? null,
            otelPublicCertificate: $parameters['otel_public_certificate'],
            otelCaCertificate: $parameters['otel_ca_certificate'],
            otelPrivateKey: $parameters['otel_private_key'],
            tokens: array_map($this->token(...), $parameters['tokens'] ?? []),
            createHostAuto: $parameters['create_host_auto'] ?? false,
            hosts: array_map(
                fn (array $host): AgentHostOutput => new AgentHostOutput(
                    id: $host['id'],
                    name: $hostNames[$host['id']] ?? null,
                    address: $host['address'],
                    port: $host['port'],
                    token: isset($host['token']) ? $this->token($host['token']) : null,
                    pollerCaCertificate: $host['poller_ca_certificate'],
                    pollerCaName: $host['poller_ca_name'] ?? null,
                ),
                $parameters['hosts'],
            ),
        );
    }

    /**
     * @param TokenParameters $token
     */
    private function token(array $token): AgentTokenOutput
    {
        return new AgentTokenOutput($token['name'], $token['creator_id']);
    }
}
