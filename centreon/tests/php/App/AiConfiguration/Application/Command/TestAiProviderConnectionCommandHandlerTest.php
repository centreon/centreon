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

namespace Tests\App\AiConfiguration\Application\Command;

use App\AiConfiguration\Application\Command\TestAiProviderConnectionCommand;
use App\AiConfiguration\Application\Command\TestAiProviderConnectionCommandHandler;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProvider;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderId;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderName;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderTypeEnum;
use App\AiConfiguration\Domain\Aggregate\AiProvider\ApiToken;
use App\AiConfiguration\Domain\Aggregate\AiProvider\EndpointUrl;
use App\AiConfiguration\Domain\Aggregate\AiProvider\ModelName;
use App\AiConfiguration\Domain\Aggregate\AiProvider\StoredApiToken;
use App\AiConfiguration\Domain\Llm\Exception\ApiTokenUnavailableException;
use App\AiConfiguration\Domain\Llm\Exception\LlmRequestFailedException;
use App\AiConfiguration\Domain\Llm\LlmResponse;
use App\AiConfiguration\Domain\Llm\LlmUsage;
use App\Shared\Application\Command\NonTransactionalCommand;
use PHPUnit\Framework\TestCase;
use Tests\App\AiConfiguration\Infrastructure\Double\FakeAiProviderRepository;
use Tests\App\AiConfiguration\Infrastructure\Double\FakeLlmClient;
use Tests\App\AiConfiguration\Infrastructure\Double\FakeLlmClientFactory;

final class TestAiProviderConnectionCommandHandlerTest extends TestCase
{
    private FakeAiProviderRepository $repository;

    protected function setUp(): void
    {
        $this->repository = new FakeAiProviderRepository();
    }

    public function testSuccessWithTheTypedToken(): void
    {
        $handler = $this->handler(new FakeLlmClient(
            response: new LlmResponse('pong', 'claude-sonnet-4-6', new LlmUsage(5, 1))
        ));

        $result = $handler($this->command(apiToken: new ApiToken('typed-token')));

        self::assertTrue($result->success);
        self::assertSame('claude-sonnet-4-6', $result->model);
    }

    public function testSendsAShortRequestThatNeedsNoAnswer(): void
    {
        $client = new FakeLlmClient();

        ($this->handler($client))($this->command(apiToken: new ApiToken('typed-token')));

        self::assertNotNull($client->lastRequest);
        self::assertSame(30, $client->lastRequest->timeoutSeconds);
        self::assertFalse($client->lastRequest->requiresAnswer);
    }

    public function testFailureReportsTheProviderError(): void
    {
        $handler = $this->handler(new FakeLlmClient(
            exception: LlmRequestFailedException::fromProviderError(401, 'invalid token')
        ));

        $result = $handler($this->command(apiToken: new ApiToken('bad-token')));

        self::assertFalse($result->success);
        self::assertNotNull($result->message);
    }

    public function testUsesTheStoredTokenWhenNoneIsTyped(): void
    {
        $provider = $this->aiProvider();
        $this->repository->add($provider);
        $client = new FakeLlmClient(response: new LlmResponse('pong', 'm', new LlmUsage(5, 1)));
        $handler = $this->handler($client);

        $result = $handler($this->command(apiToken: null, id: $provider->id()->value));

        self::assertTrue($result->success);
        // the stored provider was loaded and the client was called
        self::assertNotNull($client->lastRequest);
    }

    public function testTheConnectionSpecCarriesTheTargetTheTokenAndTheModel(): void
    {
        $factory = new FakeLlmClientFactory(new FakeLlmClient());
        $handler = new TestAiProviderConnectionCommandHandler($this->repository, $factory);

        $handler($this->command(apiToken: new ApiToken('typed-token')));

        $spec = $factory->lastConnectionSpec;
        self::assertNotNull($spec);
        self::assertSame(AiProviderTypeEnum::Anthropic, $spec->type);
        self::assertSame('https://api.anthropic.com', $spec->endpointUrl->value);
        self::assertSame('typed-token', $spec->apiToken?->value);
        self::assertSame('claude-sonnet-4-6', $spec->model?->value);
    }

    public function testARefusalStillProvesTheConnection(): void
    {
        $handler = $this->handler(new FakeLlmClient(
            response: new LlmResponse('', 'claude-sonnet-4-6', new LlmUsage(5, 1), refusal: 'declined')
        ));

        $result = $handler($this->command(apiToken: new ApiToken('typed-token')));

        self::assertTrue($result->success);
    }

    public function testUsesTheStoredTokenOfACuratedTypeWhoseStoredEndpointIsStale(): void
    {
        $provider = $this->aiProvider(AiProviderTypeEnum::Anthropic, 'https://llm.example.org');
        $this->repository->add($provider);
        $client = new FakeLlmClient(response: new LlmResponse('pong', 'm', new LlmUsage(5, 1)));
        $factory = new FakeLlmClientFactory($client);
        $handler = new TestAiProviderConnectionCommandHandler($this->repository, $factory);

        // the form sends the endpoint, which the processor resolves to the official one
        $result = $handler($this->command(apiToken: null, id: $provider->id()->value));

        self::assertTrue($result->success);
        self::assertNotNull($client->lastRequest);
        self::assertSame('https://api.anthropic.com', $factory->lastConnectionSpec?->endpointUrl->value);
    }

    public function testRefusesTheStoredTokenForAnotherEndpoint(): void
    {
        $provider = $this->aiProvider(AiProviderTypeEnum::Bedrock, 'https://bedrock-mantle.us-east-1.api.aws');
        $this->repository->add($provider);
        $client = new FakeLlmClient(response: new LlmResponse('pong', 'm', new LlmUsage(5, 1)));
        $handler = $this->handler($client);

        $result = $handler($this->command(
            apiToken: null,
            id: $provider->id()->value,
            endpointUrl: 'https://bedrock-mantle.eu-west-1.api.aws',
            type: AiProviderTypeEnum::Bedrock,
        ));

        self::assertFalse($result->success);
        self::assertNull($client->lastRequest);
    }

    public function testRefusesTheStoredTokenForAnotherType(): void
    {
        $provider = $this->aiProvider();
        $this->repository->add($provider);
        $client = new FakeLlmClient(response: new LlmResponse('pong', 'm', new LlmUsage(5, 1)));
        $handler = $this->handler($client);

        $result = $handler($this->command(
            apiToken: null,
            id: $provider->id()->value,
            type: AiProviderTypeEnum::Mistral,
            endpointUrl: 'https://api.mistral.ai',
        ));

        self::assertFalse($result->success);
        self::assertNull($client->lastRequest);
    }

    public function testAServerThatMayNeedNoTokenIsTestedWithoutTheStoredOne(): void
    {
        $provider = $this->aiProvider();
        $this->repository->add($provider);
        $factory = new FakeLlmClientFactory(new FakeLlmClient(response: new LlmResponse('pong', 'm', new LlmUsage(5, 1))));
        $handler = new TestAiProviderConnectionCommandHandler($this->repository, $factory);

        $result = $handler($this->command(
            apiToken: null,
            id: $provider->id()->value,
            type: AiProviderTypeEnum::OpenAiCompatible,
            endpointUrl: 'http://ollama.internal:11434',
        ));

        self::assertTrue($result->success);
        self::assertNotNull($factory->lastConnectionSpec);
        self::assertNull($factory->lastConnectionSpec->apiToken);
    }

    public function testTheStoredTokenOfAGatewayIsStillUsedOnItsOwnEndpoint(): void
    {
        $provider = new AiProvider(
            id: null,
            name: new AiProviderName('Gateway'),
            type: AiProviderTypeEnum::OpenAiCompatible,
            endpointUrl: new EndpointUrl('https://llm-gateway.example.com'),
            apiToken: new StoredApiToken('gateway-token'),
            defaultModel: new ModelName('a-model'),
            fastModel: null,
            description: null,
            isActivated: false,
        );
        $this->repository->add($provider);
        $factory = new FakeLlmClientFactory(new FakeLlmClient(response: new LlmResponse('pong', 'm', new LlmUsage(5, 1))));
        $handler = new TestAiProviderConnectionCommandHandler($this->repository, $factory);

        $handler($this->command(
            apiToken: null,
            id: $provider->id()->value,
            type: AiProviderTypeEnum::OpenAiCompatible,
            endpointUrl: 'https://llm-gateway.example.com',
        ));

        self::assertSame('gateway-token', $factory->lastConnectionSpec?->apiToken?->value);
    }

    public function testANewServerThatMayNeedNoTokenIsTestedWithoutOne(): void
    {
        $factory = new FakeLlmClientFactory(new FakeLlmClient(response: new LlmResponse('pong', 'm', new LlmUsage(5, 1))));
        $handler = new TestAiProviderConnectionCommandHandler($this->repository, $factory);

        $result = $handler($this->command(
            apiToken: null,
            type: AiProviderTypeEnum::OpenAiCompatible,
            endpointUrl: 'http://ollama.internal:11434',
        ));

        self::assertTrue($result->success);
        self::assertNull($factory->lastConnectionSpec?->apiToken);
    }

    public function testNoTokenAndNoIdFails(): void
    {
        $handler = $this->handler(new FakeLlmClient());

        $result = $handler($this->command(apiToken: null));

        self::assertFalse($result->success);
    }

    public function testAnUnavailableVaultTokenPropagates(): void
    {
        // a platform failure, not a provider answer: it must be mapped and logged as such
        $provider = $this->aiProvider();
        $this->repository->add($provider);
        $handler = new TestAiProviderConnectionCommandHandler(
            $this->repository,
            new FakeLlmClientFactory(exception: ApiTokenUnavailableException::fromVault())
        );

        $this->expectException(ApiTokenUnavailableException::class);

        $handler($this->command(apiToken: null, id: $provider->id()->value));
    }

    public function testTheCommandRunsInTheBusTransaction(): void
    {
        self::assertFalse(new \ReflectionClass(TestAiProviderConnectionCommand::class)->implementsInterface(NonTransactionalCommand::class));
    }

    private function handler(FakeLlmClient $client): TestAiProviderConnectionCommandHandler
    {
        return new TestAiProviderConnectionCommandHandler(
            $this->repository,
            new FakeLlmClientFactory($client)
        );
    }

    private function command(
        ?ApiToken $apiToken,
        ?int $id = null,
        AiProviderTypeEnum $type = AiProviderTypeEnum::Anthropic,
        string $endpointUrl = 'https://api.anthropic.com',
    ): TestAiProviderConnectionCommand {
        return new TestAiProviderConnectionCommand(
            type: $type,
            model: new ModelName('claude-sonnet-4-6'),
            endpointUrl: new EndpointUrl($endpointUrl),
            apiToken: $apiToken,
            id: $id !== null ? new AiProviderId($id) : null,
        );
    }

    private function aiProvider(
        AiProviderTypeEnum $type = AiProviderTypeEnum::Anthropic,
        string $endpointUrl = 'https://api.anthropic.com',
    ): AiProvider {
        return new AiProvider(
            id: null,
            name: new AiProviderName('Anthropic production'),
            type: $type,
            endpointUrl: new EndpointUrl($endpointUrl),
            apiToken: new StoredApiToken('initial-token'),
            defaultModel: new ModelName('claude-sonnet-4-6'),
            fastModel: null,
            description: null,
            isActivated: true,
        );
    }
}
