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

use App\AiConfiguration\Domain\Llm\Exception\PriceCatalogUnavailableException;
use App\AiConfiguration\Domain\Llm\ModelPriceCatalogInterface;
use App\AiConfiguration\Domain\Model\AiProvider\AiProviderTypeEnum;
use App\AiConfiguration\Domain\Model\AiProvider\TierPricing;
use App\Shared\Infrastructure\Proxy\HttpProxyProviderInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Reads token prices from LiteLLM's community price catalog (hosted on GitHub).
 * The catalog is fetched through the platform proxy and cached for a day.
 * Prices are published per token in USD; they are returned per 1M tokens.
 */
final class LiteLlmModelPriceCatalog implements ModelPriceCatalogInterface
{
    private const CATALOG_URL = 'https://raw.githubusercontent.com/BerriAI/litellm/main/model_prices_and_context_window.json';
    private const TIMEOUT_SECONDS = 20;
    private const CACHE_KEY = 'ai_provider_litellm_model_prices';
    private const CACHE_TTL_SECONDS = 86400;

    /** Far above any published price: beyond it, the entry is a mistake. */
    private const MAX_PRICE_PER_MILLION = 10_000;

    /** LiteLLM key prefix per provider type (curated providers use bare or prefixed keys). */
    private const PROVIDER_SLUG = [
        AiProviderTypeEnum::Anthropic->value => 'anthropic',
        AiProviderTypeEnum::OpenAi->value => 'openai',
        AiProviderTypeEnum::Mistral->value => 'mistral',
        AiProviderTypeEnum::Google->value => 'gemini',
    ];

    /** @var array<string, mixed>|null */
    private ?array $catalog = null;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly HttpProxyProviderInterface $proxyProvider,
        private readonly CacheInterface $cache,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function priceFor(string $model, AiProviderTypeEnum $type): ?TierPricing
    {
        $catalog = $this->catalog();

        // LiteLLM keys are sometimes bare (gpt-4o, claude-sonnet-4-6) and
        // sometimes provider-prefixed (mistral/mistral-small-latest); try the
        // name as given, then prefixed with the provider slug. Exact match
        // only — no fuzzy matching that could return a wrong price.
        $entry = $catalog[$model] ?? null;
        $prefix = self::PROVIDER_SLUG[$type->value] ?? null;
        if ($entry === null && $prefix !== null) {
            $entry = $catalog["{$prefix}/{$model}"] ?? null;
        }

        if (! \is_array($entry)) {
            return null;
        }

        $input = $this->pricePerMillion($entry['input_cost_per_token'] ?? null);
        $output = $this->pricePerMillion($entry['output_cost_per_token'] ?? null);
        if ($input === null || $output === null) {
            return null;
        }

        return new TierPricing(inputPricePerMillion: $input, outputPricePerMillion: $output);
    }

    /**
     * The catalog is maintained by its community: a price that is not a plausible number is no price.
     */
    private function pricePerMillion(mixed $costPerToken): ?float
    {
        if (! \is_int($costPerToken) && ! \is_float($costPerToken)) {
            return null;
        }

        // LiteLLM publishes per-token prices (e.g. 4e-07); multiplying by 1M to
        // get the per-million price reintroduces binary float error (0.4 lands
        // on 0.39999999999999997). Round to 6 decimals: enough for sub-cent
        // per-million prices, and it removes the artifact from the prefill.
        $price = round($costPerToken * 1_000_000, 6);

        return $price >= 0 && $price <= self::MAX_PRICE_PER_MILLION ? $price : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function catalog(): array
    {
        if ($this->catalog !== null) {
            return $this->catalog;
        }

        // cached for a day: the catalog is ~1.5 MB and prices change slowly, so
        // the form prefill must not re-download it on every click. A failed
        // fetch is not cached (the callback exception propagates).
        /** @var array<string, mixed> $catalog */
        $catalog = $this->cache->get(self::CACHE_KEY, function (ItemInterface $item): array {
            $item->expiresAfter(self::CACHE_TTL_SECONDS);

            return $this->fetch();
        });

        $this->catalog = $catalog;

        return $catalog;
    }

    /**
     * @throws PriceCatalogUnavailableException when the catalog can not be fetched
     * @return array<string, mixed>
     */
    private function fetch(): array
    {
        $options = ['timeout' => self::TIMEOUT_SECONDS];
        $proxyUrl = $this->proxyProvider->findProxyUrl();
        if ($proxyUrl instanceof \App\Shared\Infrastructure\Proxy\ProxyUrl) {
            $options['proxy'] = $proxyUrl->value;
            if ($proxyUrl->vaultPasswordSkipped) {
                $this->logger->warning(
                    'The proxy password is stored in the vault, which this request can not read: '
                    . 'the price catalog is fetched through the proxy without authentication'
                );
            }
        }

        try {
            /** @var array<string, mixed> $catalog */
            $catalog = $this->httpClient->request('GET', self::CATALOG_URL, $options)->toArray();
        } catch (HttpClientExceptionInterface $exception) {
            throw PriceCatalogUnavailableException::fromFetchError($exception->getMessage(), $exception);
        }

        return $catalog;
    }
}
