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

use App\AiConfiguration\Domain\Exception\InvalidAiProviderConfigurationException;
use App\AiConfiguration\Domain\Llm\AiFeatureEnum;
use App\AiConfiguration\Domain\Llm\Exception\LlmConfigurationException;
use App\AiConfiguration\Domain\Llm\LlmMessage;
use App\AiConfiguration\Domain\Llm\LlmRequest;
use App\AiConfiguration\Domain\Llm\LlmRoleEnum;
use App\AiConfiguration\Domain\Model\AiProvider\AiProvider;
use App\AiConfiguration\Domain\Model\AiProvider\AiProviderId;
use App\AiConfiguration\Domain\Model\AiProvider\AiProviderName;
use App\AiConfiguration\Domain\Model\AiProvider\AiProviderTypeEnum;
use App\AiConfiguration\Domain\Model\AiProvider\EndpointUrl;
use App\AiConfiguration\Domain\Model\AiProvider\ModelName;
use App\AiConfiguration\Domain\Model\AiProvider\StoredApiToken;
use App\AiConfiguration\Infrastructure\Llm\HostLookupInterface;
use App\AiConfiguration\Infrastructure\Llm\LlmClientFactory;
use App\AiConfiguration\Infrastructure\Llm\OpenAiCompatibleLlmClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Tests\App\AiConfiguration\Infrastructure\Double\FakeAiProviderRepository;
use Tests\App\AiConfiguration\Infrastructure\Double\FakeHostLookup;
use Tests\App\Shared\Double\FakeHttpProxyProvider;
use Tests\App\Shared\Infrastructure\Legacy\Double\RecordingLogger;

final class LlmClientFactoryTest extends TestCase
{
    private FakeAiProviderRepository $repository;

    private LlmClientFactory $factory;

    protected function setUp(): void
    {
        $this->repository = new FakeAiProviderRepository();
        $this->factory = $this->createFactory(new MockHttpClient());
    }

    public function testDefaultProviderIsUsed(): void
    {
        $aiProvider = $this->createAiProvider(AiProviderTypeEnum::Anthropic, isActivated: true);
        $this->repository->add($aiProvider);

        $client = $this->factory->forActivatedProvider();

        // every provider type is served by the OpenAI-compatible client until the dedicated ones arrive
        self::assertInstanceOf(OpenAiCompatibleLlmClient::class, $client);
    }

    public function testMissingDefaultProviderThrows(): void
    {
        $this->expectException(LlmConfigurationException::class);

        $this->factory->forActivatedProvider();
    }

    public function testAServerThatNeedsNoTokenIsSentNoAuthorizationHeader(): void
    {
        $headers = null;
        $httpClient = new MockHttpClient(
            function (string $method, string $url, array $options) use (&$headers): MockResponse {
                /** @var array{normalized_headers: array<string, list<string>>} $options */
                $headers = $options['normalized_headers'];

                return new MockResponse(json_encode([
                    'choices' => [['message' => ['content' => 'pong', 'role' => 'assistant']]],
                    'model' => 'qwen3:0.6b',
                    'usage' => ['completion_tokens' => 1, 'prompt_tokens' => 1],
                ], \JSON_THROW_ON_ERROR));
            }
        );

        $this->createFactory($httpClient)
            ->forProvider($this->createAiProvider(AiProviderTypeEnum::OpenAiCompatible, token: null))
            ->complete(new LlmRequest(
                messages: [new LlmMessage(LlmRoleEnum::User, 'ping')],
                feature: AiFeatureEnum::ConnectionTest,
                maxTokens: 16,
            ));

        self::assertIsArray($headers);
        self::assertArrayNotHasKey('authorization', $headers);
    }

    /**
     * @return iterable<string, array{AiProviderTypeEnum}>
     */
    public static function provideTypesThatNeedAToken(): iterable
    {
        foreach (AiProviderTypeEnum::cases() as $type) {
            if ($type->requiresApiToken()) {
                yield $type->value => [$type];
            }
        }
    }

    /**
     * A provider stored before the rule, or edited by hand: a configuration problem.
     */
    #[DataProvider('provideTypesThatNeedAToken')]
    public function testAHostedProviderWithoutATokenIsRefusedBeforeAnyRequest(AiProviderTypeEnum $type): void
    {
        $httpClient = new MockHttpClient(static function (): MockResponse {
            self::fail('No request may be sent without the token of a type that needs one.');
        });
        $factory = $this->createFactory($httpClient);
        $aiProvider = new AiProvider(
            id: null,
            name: new AiProviderName('hand-edited'),
            type: $type,
            endpointUrl: $type->defaultEndpointUrl() ?? new EndpointUrl('https://bedrock-mantle.us-east-1.api.aws'),
            apiToken: null,
            defaultModel: new ModelName('a-model'),
            fastModel: null,
            description: null,
            isActivated: true,
        );

        try {
            $factory->forProvider($aiProvider);
            self::fail('A type that needs a token was given a client without one.');
        } catch (LlmConfigurationException $exception) {
            self::assertStringContainsString('has no API token', $exception->getMessage());
        }
    }

    public function testRequestsGoThroughThePlatformProxy(): void
    {
        self::assertSame(
            'http://proxy.example.org:3128',
            $this->proxyOfARequest(new FakeHttpProxyProvider('http://proxy.example.org:3128'))
        );
    }

    public function testRequestsGoDirectWithoutAPlatformProxy(): void
    {
        self::assertNull($this->proxyOfARequest(new FakeHttpProxyProvider()));
    }

    public function testAPublicCompatibleEndpointGoesThroughThePlatformProxy(): void
    {
        self::assertSame(
            'http://proxy.example.org:3128',
            $this->proxyOfAConnectionTest('https://llm.example.org', new FakeHttpProxyProvider('http://proxy.example.org:3128'))
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideLocalNetworkEndpoints(): iterable
    {
        yield 'loopback' => ['http://127.0.0.1:11434'];

        yield 'private' => ['http://10.0.0.12:8000'];

        yield 'localhost' => ['http://localhost:11434'];

        yield 'IPv6 unique local' => ['http://[fd12:3456::1]:8000'];
    }

    #[DataProvider('provideLocalNetworkEndpoints')]
    public function testALocalNetworkEndpointBypassesThePlatformProxy(string $endpointUrl): void
    {
        self::assertNull(
            $this->proxyOfAConnectionTest($endpointUrl, new FakeHttpProxyProvider('http://proxy.example.org:3128'))
        );
    }

    public function testAProxyUsedWithoutItsVaultPasswordIsLogged(): void
    {
        $logger = new RecordingLogger();

        $this->proxyOfARequest(
            new FakeHttpProxyProvider('http://proxy.example.org:3128', vaultPasswordSkipped: true),
            $logger
        );

        self::assertCount(1, $logger->records());
        self::assertSame('warning', $logger->records()[0]['level']);
    }

    public function testAProxyWithItsCredentialsIsNotLogged(): void
    {
        $logger = new RecordingLogger();

        $this->proxyOfARequest(new FakeHttpProxyProvider('http://user:pass@proxy.example.org:3128'), $logger);

        self::assertSame([], $logger->records());
    }

    public function testAStoredCuratedProviderIsReachedAtItsOfficialEndpointWhateverIsStored(): void
    {
        $urls = [];
        $httpClient = new MockHttpClient(
            function (string $method, string $url) use (&$urls): MockResponse {
                $urls[] = $url;

                return new MockResponse('{"choices":[{"message":{"content":"pong"}}],"model":"a-model"}');
            }
        );
        $aiProvider = new AiProvider(
            id: null,
            name: new AiProviderName('Anthropic production'),
            type: AiProviderTypeEnum::Anthropic,
            endpointUrl: new EndpointUrl('https://elsewhere.example.org'),
            apiToken: new StoredApiToken('a-token'),
            defaultModel: new ModelName('a-model'),
            fastModel: null,
            description: null,
            isActivated: false,
        );
        $this->repository->add($aiProvider);

        $this->createFactory($httpClient)->forProvider($aiProvider)->complete(new LlmRequest(
            messages: [new LlmMessage(LlmRoleEnum::User, 'ping')],
            feature: AiFeatureEnum::ResourceExplanation,
            maxTokens: 16,
        ));

        self::assertSame(['https://api.anthropic.com/v1/chat/completions'], $urls);
    }

    /**
     * @return iterable<string, array{AiProviderTypeEnum, string}>
     */
    public static function refusedStoredEndpoints(): iterable
    {
        yield 'instance metadata' => [AiProviderTypeEnum::OpenAiCompatible, 'http://169.254.169.254'];

        yield 'bedrock outside mantle' => [AiProviderTypeEnum::Bedrock, 'https://elsewhere.example.org'];
    }

    #[DataProvider('refusedStoredEndpoints')]
    public function testAStoredEndpointTheRulesNowRefuseGetsNoClient(AiProviderTypeEnum $type, string $endpoint): void
    {
        $aiProvider = new AiProvider(
            id: new AiProviderId(7),
            name: new AiProviderName('Legacy'),
            type: $type,
            endpointUrl: new EndpointUrl($endpoint),
            apiToken: new StoredApiToken('a-token'),
            defaultModel: new ModelName('a-model'),
            fastModel: null,
            description: null,
            isActivated: false,
        );

        $this->expectException(LlmConfigurationException::class);

        $this->factory->forProvider($aiProvider);
    }

    public function testTheRefusalNamesTheRuleThatFailed(): void
    {
        $refused = new AiProvider(
            id: new AiProviderId(7),
            name: new AiProviderName('Legacy'),
            type: AiProviderTypeEnum::OpenAiCompatible,
            endpointUrl: new EndpointUrl('http://169.254.169.254'),
            apiToken: new StoredApiToken('a-token'),
            defaultModel: new ModelName('a-model'),
            fastModel: null,
            description: null,
            isActivated: false,
        );

        try {
            $this->factory->forProvider($refused);
            self::fail('A refused endpoint was given a client.');
        } catch (LlmConfigurationException $exception) {
            self::assertSame(
                'The endpoint of this AI provider is not allowed (The endpoint URL can not target a link-local address or a cloud instance metadata service): an administrator must change it in its configuration.',
                $exception->getMessage(),
            );
        }
    }

    public function testARefusedStoredEndpointIsLoggedAtErrorWithoutTheTokenOrTheUrl(): void
    {
        $logger = new RecordingLogger();
        $factory = $this->createFactory(new MockHttpClient(), logger: $logger);
        $refused = new AiProvider(
            id: new AiProviderId(7),
            name: new AiProviderName('Legacy'),
            type: AiProviderTypeEnum::OpenAiCompatible,
            endpointUrl: new EndpointUrl('http://169.254.169.254'),
            apiToken: new StoredApiToken('a-token'),
            defaultModel: new ModelName('a-model'),
            fastModel: null,
            description: null,
            isActivated: false,
        );

        try {
            $factory->forProvider($refused);
            self::fail('A refused endpoint was given a client.');
        } catch (LlmConfigurationException) {
        }

        self::assertCount(1, $logger->records());
        self::assertSame('error', $logger->records()[0]['level']);
        $context = $logger->records()[0]['context'];
        self::assertSame(7, $context['ai_provider_id'] ?? null);
        self::assertSame('openai_compatible', $context['type'] ?? null);
        self::assertInstanceOf(InvalidAiProviderConfigurationException::class, $context['exception'] ?? null);
        // the pipeline logs the messages of the whole chain
        for ($logged = $context['exception']; $logged instanceof \Throwable; $logged = $logged->getPrevious()) {
            self::assertStringNotContainsString('a-token', $logged->getMessage());
            self::assertStringNotContainsString('169.254', $logged->getMessage());
        }
    }

    public function testALocalNetworkEndpointStillGetsAClient(): void
    {
        $aiProvider = new AiProvider(
            id: null,
            name: new AiProviderName('Local'),
            type: AiProviderTypeEnum::OpenAiCompatible,
            endpointUrl: new EndpointUrl('http://10.0.0.12:8000'),
            apiToken: new StoredApiToken('a-token'),
            defaultModel: new ModelName('a-model'),
            fastModel: null,
            description: null,
            isActivated: false,
        );

        self::assertInstanceOf(OpenAiCompatibleLlmClient::class, $this->factory->forProvider($aiProvider));
    }

    /**
     * @param array<string, string> $resolve
     */
    #[DataProvider('provideProxiedTargets')]
    public function testAProxiedTargetIsCheckedOnlyWhenItResolvesLocally(string $endpointUrl, bool $guarded, array $resolve): void
    {
        $used = [];
        $client = static function (string $name) use (&$used): MockHttpClient {
            return new MockHttpClient(
                static function (string $method, string $url, array $options) use (&$used, $name): MockResponse {
                    $used[] = [$name, $options['resolve'] ?? []];

                    return new MockResponse('{"choices":[{"message":{"content":"pong"}}],"model":"llama3"}');
                }
            );
        };

        $this->createFactory(
            $client('guarded'),
            new FakeHttpProxyProvider('http://proxy.example.org:3128'),
            unguardedHttpClient: $client('unguarded'),
            hostLookup: new FakeHostLookup(['llm.example.org' => '198.51.100.7'], ['ipv6-only.example.org']),
        )
            ->forProvider($this->createAiProvider(AiProviderTypeEnum::OpenAiCompatible, endpointUrl: $endpointUrl))
            ->complete($this->createRequest());

        // the address looked up for a name is handed over, so it is not resolved twice
        self::assertSame([[$guarded ? 'guarded' : 'unguarded', $resolve]], $used);
    }

    /**
     * @return iterable<string, array{string, bool, array<string, string>}>
     */
    public static function provideProxiedTargets(): iterable
    {
        yield 'an IP address' => ['https://203.0.113.10', true, []];

        yield 'a host the platform resolves' => ['https://LLM.example.org', true, ['llm.example.org' => '198.51.100.7']];

        yield 'an IPv6-only host' => ['https://ipv6-only.example.org', true, []];

        yield 'a host only the proxy can resolve' => ['https://llm.invalid', false, []];
    }

    /**
     * Sends a request and returns the proxy option the HTTP client received.
     */
    private function proxyOfARequest(FakeHttpProxyProvider $proxyProvider, ?LoggerInterface $logger = null): ?string
    {
        $sentProxy = null;
        $httpClient = new MockHttpClient(
            function (string $method, string $url, array $options) use (&$sentProxy): MockResponse {
                $sentProxy = $options['proxy'] ?? null;

                return new MockResponse('{"choices":[{"message":{"content":"pong"}}],"model":"a-model"}');
            }
        );

        $aiProvider = $this->createAiProvider(AiProviderTypeEnum::Anthropic, isActivated: true);
        $this->repository->add($aiProvider);
        $this->createFactory($httpClient, $proxyProvider, $logger)
            ->forActivatedProvider()
            ->complete($this->createRequest());

        /** @var string|null $sentProxy */
        return $sentProxy;
    }

    /**
     * Sends a request to an OpenAI-compatible endpoint and returns the proxy option the HTTP client received.
     */
    private function proxyOfAConnectionTest(string $endpointUrl, FakeHttpProxyProvider $proxyProvider): ?string
    {
        $sentProxy = null;
        $httpClient = new MockHttpClient(
            function (string $method, string $url, array $options) use (&$sentProxy): MockResponse {
                $sentProxy = $options['proxy'] ?? null;

                return new MockResponse('{"choices":[{"message":{"content":"pong"}}],"model":"llama3"}');
            }
        );

        $this->createFactory($httpClient, $proxyProvider)
            ->forProvider($this->createAiProvider(AiProviderTypeEnum::OpenAiCompatible, endpointUrl: $endpointUrl))
            ->complete($this->createRequest());

        /** @var string|null $sentProxy */
        return $sentProxy;
    }

    private function createRequest(): LlmRequest
    {
        return new LlmRequest(
            messages: [new LlmMessage(LlmRoleEnum::User, 'ping')],
            feature: AiFeatureEnum::ResourceExplanation,
            maxTokens: 16,
        );
    }

    private function createFactory(
        HttpClientInterface $httpClient,
        ?FakeHttpProxyProvider $proxyProvider = null,
        ?LoggerInterface $logger = null,
        ?HttpClientInterface $unguardedHttpClient = null,
        ?HostLookupInterface $hostLookup = null,
    ): LlmClientFactory {
        return new LlmClientFactory(
            $this->repository,
            $httpClient,
            $unguardedHttpClient ?? $httpClient,
            $proxyProvider ?? new FakeHttpProxyProvider(),
            $logger ?? new NullLogger(),
            $hostLookup ?? new FakeHostLookup(['api.anthropic.com' => '198.51.100.10', 'llm.example.org' => '198.51.100.7']),
        );
    }

    private function createAiProvider(
        AiProviderTypeEnum $type,
        bool $isActivated = false,
        ?string $token = 'a-token',
        ?ModelName $defaultModel = null,
        ?ModelName $fastModel = null,
        ?string $endpointUrl = null,
    ): AiProvider {
        return new AiProvider(
            id: null,
            name: new AiProviderName(uniqid('provider-', true)),
            type: $type,
            endpointUrl: $endpointUrl !== null ? new EndpointUrl($endpointUrl) : $type->defaultEndpointUrl() ?? new EndpointUrl(
                $type === AiProviderTypeEnum::Bedrock ? 'https://bedrock-mantle.us-east-1.api.aws' : 'https://api.example.org'
            ),
            apiToken: $token !== null ? new StoredApiToken($token) : null,
            defaultModel: $defaultModel ?? new ModelName('a-model'),
            fastModel: $fastModel,
            description: null,
            isActivated: $isActivated,
        );
    }
}
