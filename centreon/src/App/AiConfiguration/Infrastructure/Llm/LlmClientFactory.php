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

namespace App\AiConfiguration\Infrastructure\Llm;

use App\AiConfiguration\Domain\Llm\Exception\LlmConfigurationException;
use App\AiConfiguration\Domain\Llm\LlmClientFactoryInterface;
use App\AiConfiguration\Domain\Llm\LlmClientInterface;
use App\AiConfiguration\Domain\Model\AiProvider\EndpointUrl;
use App\Shared\Infrastructure\Proxy\HttpProxyProviderInterface;
use App\Shared\Infrastructure\Proxy\ProxyUrl;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class LlmClientFactory implements LlmClientFactoryInterface
{
    public function __construct(
        #[Autowire(service: 'ai_configuration.http_client')]
        private HttpClientInterface $httpClient,
        #[Autowire(service: 'http_client')]
        private HttpClientInterface $unguardedHttpClient,
        private HttpProxyProviderInterface $proxyProvider,
        private LoggerInterface $logger,
        private HostLookupInterface $hostLookup,
        private EnvAiProviderConfiguration $configuration,
    ) {
    }

    /**
     * @throws LlmConfigurationException when the AI provider configuration does not allow the request
     */
    public function forActivatedProvider(): LlmClientInterface
    {
        $connection = $this->configuration->connection()
            ?? throw LlmConfigurationException::noActivatedProvider();

        return new OpenAiCompatibleLlmClient(
            httpClient: $this->httpClientFor($connection->endpointUrl),
            endpointUrl: $connection->endpointUrl,
            apiToken: $connection->apiToken,
            defaultModel: $connection->model,
            fastModel: null,
            logger: $this->logger,
        );
    }

    /**
     * The proxy configured on the platform applies to the outbound LLM requests,
     * except to a provider on the local network (e.g. Ollama or vLLM on a LAN
     * address), which a proxy usually can not reach.
     */
    private function httpClientFor(EndpointUrl $endpointUrl): HttpClientInterface
    {
        if (LocalNetworkHost::isLocal($endpointUrl->value)) {
            return $this->httpClient;
        }

        $proxyUrl = $this->proxyProvider->findProxyUrl();
        if (! $proxyUrl instanceof ProxyUrl) {
            return $this->httpClient;
        }

        if ($proxyUrl->vaultPasswordSkipped) {
            $this->logger->warning(
                'The proxy password is stored in the vault, which this request can not read: '
                . 'the AI provider is reached through the proxy without authentication'
            );
        }

        $proxy = ['proxy' => $proxyUrl->value];
        $host = mb_strtolower(trim((string) parse_url($endpointUrl->value, \PHP_URL_HOST), '[]'));
        if (filter_var($host, \FILTER_VALIDATE_IP) !== false) {
            return $this->httpClient->withOptions($proxy);
        }

        // One lookup: its answer is handed to the guard, which then checks it
        // instead of resolving the host again.
        $address = $this->hostLookup->findIpv4Address($host);
        if ($address !== null) {
            return $this->httpClient->withOptions([...$proxy, 'resolve' => [$host => $address]]);
        }

        // an IPv6-only host: the guard looks it up itself
        if ($this->hostLookup->hasIpv6Address($host)) {
            return $this->httpClient->withOptions($proxy);
        }

        // The proxy resolves the target itself: a host the platform can not resolve
        // (no outside DNS) would be refused by the guard, so it goes to the proxy unchecked.
        $this->logger->info('The AI provider host does not resolve on the platform: it is resolved by the proxy, unchecked', [
            'host' => $host,
        ]);

        return $this->unguardedHttpClient->withOptions($proxy);
    }
}
