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

use App\AiConfiguration\Domain\Llm\AiFeatureEnum;
use App\AiConfiguration\Domain\Llm\Exception\LlmConfigurationException;
use App\AiConfiguration\Domain\Llm\LlmMessage;
use App\AiConfiguration\Domain\Llm\LlmRequest;
use App\AiConfiguration\Domain\Llm\LlmRoleEnum;
use App\AiConfiguration\Infrastructure\Llm\EnvAiProviderConfiguration;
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
use Tests\App\AiConfiguration\Infrastructure\Double\FakeHostLookup;
use Tests\App\Shared\Double\FakeHttpProxyProvider;
use Tests\App\Shared\Infrastructure\Legacy\Double\RecordingLogger;

final class LlmClientFactoryTest extends TestCase
{
    public function testDefaultProviderIsUsed(): void
    {
        $client = $this->createFactory(new MockHttpClient())->forActivatedProvider();

        self::assertInstanceOf(OpenAiCompatibleLlmClient::class, $client);
    }

    public function testMissingDefaultProviderThrows(): void
    {
        $this->expectException(LlmConfigurationException::class);

        $this->createFactory(new MockHttpClient(), configuration: $this->createConfiguration(null))->forActivatedProvider();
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
            $this->proxyOfARequest(new FakeHttpProxyProvider('http://proxy.example.org:3128'), endpointUrl: 'https://llm.example.org')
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
            $this->proxyOfARequest(new FakeHttpProxyProvider('http://proxy.example.org:3128'), endpointUrl: $endpointUrl)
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
            configuration: $this->createConfiguration($endpointUrl),
        )
            ->forActivatedProvider()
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
    private function proxyOfARequest(
        FakeHttpProxyProvider $proxyProvider,
        ?LoggerInterface $logger = null,
        string $endpointUrl = 'https://llm.example.org',
    ): ?string {
        $sentProxy = null;
        $httpClient = new MockHttpClient(
            function (string $method, string $url, array $options) use (&$sentProxy): MockResponse {
                $sentProxy = $options['proxy'] ?? null;

                return new MockResponse('{"choices":[{"message":{"content":"pong"}}],"model":"llama3"}');
            }
        );

        $this->createFactory(
            $httpClient,
            $proxyProvider,
            $logger,
            configuration: $this->createConfiguration($endpointUrl),
        )
            ->forActivatedProvider()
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

    private function createConfiguration(?string $endpointUrl = 'https://llm.example.org'): EnvAiProviderConfiguration
    {
        return new EnvAiProviderConfiguration($endpointUrl, 'llama3', 'a-token', new NullLogger());
    }

    private function createFactory(
        HttpClientInterface $httpClient,
        ?FakeHttpProxyProvider $proxyProvider = null,
        ?LoggerInterface $logger = null,
        ?HttpClientInterface $unguardedHttpClient = null,
        ?HostLookupInterface $hostLookup = null,
        ?EnvAiProviderConfiguration $configuration = null,
    ): LlmClientFactory {
        return new LlmClientFactory(
            $httpClient,
            $unguardedHttpClient ?? $httpClient,
            $proxyProvider ?? new FakeHttpProxyProvider(),
            $logger ?? new NullLogger(),
            $hostLookup ?? new FakeHostLookup(['llm.example.org' => '198.51.100.7']),
            $configuration ?? $this->createConfiguration(),
        );
    }
}
