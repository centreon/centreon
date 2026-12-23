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

namespace Tests\App\AiConfiguration\Infrastructure\Llm;

use App\AiConfiguration\Domain\Llm\Exception\PriceCatalogUnavailableException;
use App\AiConfiguration\Domain\Model\AiProvider\AiProviderTypeEnum;
use App\AiConfiguration\Infrastructure\Llm\LiteLlmModelPriceCatalog;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Tests\App\Shared\Double\FakeHttpProxyProvider;
use Tests\App\Shared\Infrastructure\Legacy\Double\RecordingLogger;

final class LiteLlmModelPriceCatalogTest extends TestCase
{
    private const CATALOG = <<<'JSON'
        {
            "gpt-4o": {
                "input_cost_per_token": 2.5e-06,
                "output_cost_per_token": 1e-05,
                "litellm_provider": "openai"
            },
            "mistral/mistral-small-latest": {
                "input_cost_per_token": 1e-07,
                "output_cost_per_token": 3e-07,
                "litellm_provider": "mistral"
            },
            "mistral/mistral-medium-latest": {
                "input_cost_per_token": 4e-07,
                "output_cost_per_token": 2e-06,
                "litellm_provider": "mistral"
            },
            "embedding-only": {
                "litellm_provider": "openai"
            }
        }
        JSON;

    public function testReturnsPerMillionPricesOnExactMatch(): void
    {
        $catalog = $this->catalog(self::CATALOG);

        $price = $catalog->priceFor('gpt-4o', AiProviderTypeEnum::OpenAi);

        self::assertNotNull($price);
        self::assertEqualsWithDelta(2.5, $price->inputPricePerMillion, 0.0001);
        self::assertEqualsWithDelta(10.0, $price->outputPricePerMillion, 0.0001);
    }

    public function testMatchesProviderPrefixedKeys(): void
    {
        // LiteLLM stores Mistral models as mistral/<name>; a bare name resolves
        $price = $this->catalog(self::CATALOG)->priceFor(
            'mistral-small-latest',
            AiProviderTypeEnum::Mistral
        );

        self::assertNotNull($price);
        self::assertEqualsWithDelta(0.1, $price->inputPricePerMillion, 0.0001);
    }

    public function testPerMillionPriceIsRoundedToAvoidFloatArtifacts(): void
    {
        // 4e-07 * 1_000_000 lands on 0.39999999999999997 in binary float;
        // the catalog must round it back to a clean 0.4 for the form prefill.
        $price = $this->catalog(self::CATALOG)->priceFor(
            'mistral-medium-latest',
            AiProviderTypeEnum::Mistral
        );

        self::assertNotNull($price);
        self::assertSame(0.4, $price->inputPricePerMillion);
        self::assertSame(2.0, $price->outputPricePerMillion);
    }

    public function testUnknownModelReturnsNull(): void
    {
        self::assertNull(
            $this->catalog(self::CATALOG)->priceFor('claude-sonnet-4-6', AiProviderTypeEnum::Anthropic)
        );
    }

    public function testModelWithoutPriceReturnsNull(): void
    {
        self::assertNull(
            $this->catalog(self::CATALOG)->priceFor('embedding-only', AiProviderTypeEnum::OpenAi)
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideImplausibleEntries(): iterable
    {
        yield 'negative input' => ['{"input_cost_per_token": -1e-06, "output_cost_per_token": 1e-05}'];

        yield 'negative output' => ['{"input_cost_per_token": 1e-06, "output_cost_per_token": -1e-05}'];

        yield 'price given per million' => ['{"input_cost_per_token": 2.5, "output_cost_per_token": 10}'];

        yield 'number too large for a float' => ['{"input_cost_per_token": 1e-06, "output_cost_per_token": 1e999}'];

        yield 'text' => ['{"input_cost_per_token": "1e-06", "output_cost_per_token": 1e-05}'];

        yield 'boolean' => ['{"input_cost_per_token": 1e-06, "output_cost_per_token": true}'];

        yield 'entry that is no object' => ['"2.5e-06"'];
    }

    #[DataProvider('provideImplausibleEntries')]
    public function testAnImplausiblePriceIsNoPrice(string $entry): void
    {
        self::assertNull($this->catalog('{"gpt-4o": ' . $entry . '}')->priceFor('gpt-4o', AiProviderTypeEnum::OpenAi));
    }

    public function testTheBoundsOfThePricesAreAccepted(): void
    {
        $price = $this->catalog('{"gpt-4o": {"input_cost_per_token": 0, "output_cost_per_token": 0.01}}')
            ->priceFor('gpt-4o', AiProviderTypeEnum::OpenAi);

        self::assertNotNull($price);
        self::assertSame(0.0, $price->inputPricePerMillion);
        self::assertSame(10_000.0, $price->outputPricePerMillion);
    }

    public function testFetchedOnlyOncePerInstance(): void
    {
        $httpClient = new MockHttpClient([
            new MockResponse(self::CATALOG),
            new MockResponse('{}'),
        ]);
        $catalog = new LiteLlmModelPriceCatalog($httpClient, new FakeHttpProxyProvider(), new ArrayAdapter(), new NullLogger());

        $catalog->priceFor('gpt-4o', AiProviderTypeEnum::OpenAi);

        $second = $catalog->priceFor('gpt-4o', AiProviderTypeEnum::OpenAi);

        // a second lookup must not trigger a second request (still found)
        self::assertNotNull($second);
        self::assertSame(1, $httpClient->getRequestsCount());
    }

    public function testTheCatalogIsFetchedThroughThePlatformProxy(): void
    {
        $sentProxy = null;
        $httpClient = new MockHttpClient(
            static function (string $method, string $url, array $options) use (&$sentProxy): MockResponse {
                $sentProxy = $options['proxy'] ?? null;

                return new MockResponse(self::CATALOG);
            }
        );
        $catalog = new LiteLlmModelPriceCatalog(
            $httpClient,
            new FakeHttpProxyProvider('http://proxy.example.org:3128'),
            new ArrayAdapter(),
            new NullLogger()
        );

        self::assertNotNull($catalog->priceFor('gpt-4o', AiProviderTypeEnum::OpenAi));
        self::assertSame('http://proxy.example.org:3128', $sentProxy);
    }

    public function testAProxyWithoutItsVaultPasswordIsLogged(): void
    {
        $logger = new RecordingLogger();
        $catalog = new LiteLlmModelPriceCatalog(
            new MockHttpClient(new MockResponse(self::CATALOG)),
            new FakeHttpProxyProvider('http://proxy.example.org:3128', vaultPasswordSkipped: true),
            new ArrayAdapter(),
            $logger
        );

        $catalog->priceFor('gpt-4o', AiProviderTypeEnum::OpenAi);

        self::assertCount(1, $logger->records());
        self::assertSame('warning', $logger->records()[0]['level']);
    }

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function provideFailingResponses(): iterable
    {
        yield 'transport failure' => [new MockResponse('', ['error' => 'network down'])];

        yield 'server error' => [new MockResponse('oops', ['http_code' => 503])];

        yield 'invalid JSON' => [new MockResponse('not json')];
    }

    #[DataProvider('provideFailingResponses')]
    public function testAFetchFailureIsReportedAsAnUnavailablePriceList(MockResponse $response): void
    {
        $catalog = new LiteLlmModelPriceCatalog(new MockHttpClient($response), new FakeHttpProxyProvider(), new ArrayAdapter(), new NullLogger());

        $this->expectException(PriceCatalogUnavailableException::class);
        $this->expectExceptionMessage('The model price list can not be fetched');

        $catalog->priceFor('gpt-4o', AiProviderTypeEnum::OpenAi);
    }

    private function catalog(string $json): LiteLlmModelPriceCatalog
    {
        return new LiteLlmModelPriceCatalog(
            new MockHttpClient([new MockResponse($json)]),
            new FakeHttpProxyProvider(),
            new ArrayAdapter(),
            new NullLogger()
        );
    }
}
