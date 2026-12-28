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

use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AbstractConfigurationParameters;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\CmaConfigurationParameters;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\TelegrafConfigurationParameters;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\AgentHostInput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\AgentTokenInput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\CentreonAgentConfigurationInput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\CreateAgentConfigurationInput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\TelegrafConfigurationInput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\UpdateAgentConfigurationInput;
use App\Shared\Infrastructure\TransformerInterface;
use Webmozart\Assert\Assert;

/**
 * The parameters of the agent type an input is for, under the names they are stored with.
 *
 * @implements TransformerInterface<CreateAgentConfigurationInput|UpdateAgentConfigurationInput, AbstractConfigurationParameters>
 */
final readonly class AbstractConfigurationParametersTransformer implements TransformerInterface
{
    public function transform(mixed $from): AbstractConfigurationParameters
    {
        if ($from->telegraf instanceof TelegrafConfigurationInput) {
            return $this->telegraf($from->telegraf);
        }

        Assert::isInstanceOf($from->centreonAgent, CentreonAgentConfigurationInput::class);

        return $this->centreonAgent($from->centreonAgent);
    }

    private function telegraf(TelegrafConfigurationInput $input): TelegrafConfigurationParameters
    {
        return new TelegrafConfigurationParameters([
            'otel_public_certificate' => $input->otelPublicCertificate,
            'otel_ca_certificate' => $input->otelCaCertificate,
            'otel_private_key' => $input->otelPrivateKey,
            'conf_server_port' => $input->confServerPort,
            'conf_certificate' => $input->confCertificate,
            'conf_private_key' => $input->confPrivateKey,
        ]);
    }

    private function centreonAgent(CentreonAgentConfigurationInput $input): CmaConfigurationParameters
    {
        return new CmaConfigurationParameters([
            CmaConfigurationParameters::PARAM_AGENT_INITIATED => $input->agentInitiated,
            CmaConfigurationParameters::PARAM_POLLER_INITIATED => $input->pollerInitiated,
            CmaConfigurationParameters::PARAM_PORT => $input->agentInitiated ? $input->port : null,
            CmaConfigurationParameters::PARAM_OTEL_PUBLIC_CERTIFICATE => $input->otelPublicCertificate,
            CmaConfigurationParameters::PARAM_OTEL_CA_CERTIFICATE => $input->otelCaCertificate,
            CmaConfigurationParameters::PARAM_OTEL_PRIVATE_KEY => $input->otelPrivateKey,
            CmaConfigurationParameters::PARAM_TOKENS => array_values(array_map($this->token(...), $input->tokens)),
            CmaConfigurationParameters::PARAM_CREATE_HOST_AUTO => $input->agentInitiated && $input->createHostAuto,
            CmaConfigurationParameters::PARAM_HOSTS => array_values(array_map($this->host(...), $input->hosts)),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function host(AgentHostInput $host): array
    {
        return [
            CmaConfigurationParameters::HOST_ID => $host->id,
            CmaConfigurationParameters::HOST_ADDRESS => $host->address,
            CmaConfigurationParameters::HOST_PORT => $host->port,
            CmaConfigurationParameters::HOST_POLLER_CA_CERTIFICATE => $host->pollerCaCertificate,
            CmaConfigurationParameters::HOST_POLLER_CA_NAME => $host->pollerCaName !== '' ? $host->pollerCaName : null,
            CmaConfigurationParameters::HOST_TOKEN => $host->token instanceof AgentTokenInput ? $this->token($host->token) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function token(AgentTokenInput $token): array
    {
        return [
            CmaConfigurationParameters::TOKEN_NAME => $token->name,
            CmaConfigurationParameters::TOKEN_CREATOR_ID => $token->creatorId,
        ];
    }
}
