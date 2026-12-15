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

namespace Tests\App\AiConfiguration\Domain\Aggregate\AiProvider;

use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProvider;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderId;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderName;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderTypeEnum;
use App\AiConfiguration\Domain\Aggregate\AiProvider\EndpointUrl;
use App\AiConfiguration\Domain\Aggregate\AiProvider\ModelName;
use App\AiConfiguration\Domain\Aggregate\AiProvider\StoredApiToken;
use App\AiConfiguration\Domain\Exception\InvalidAiProviderConfigurationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AiProviderTest extends TestCase
{
    public function testAnOpenAiCompatibleServerMayBeCreatedWithoutAToken(): void
    {
        $aiProvider = AiProvider::create(
            name: new AiProviderName('Local Ollama'),
            type: AiProviderTypeEnum::OpenAiCompatible,
            endpointUrl: new EndpointUrl('http://ollama.internal:11434'),
            apiToken: null,
            defaultModel: new ModelName('llama3'),
            fastModel: null,
            description: null,
            isActivated: false,
        );

        self::assertNull($aiProvider->apiToken());
    }

    /**
     * @return iterable<string, array{AiProviderTypeEnum, string}>
     */
    public static function provideTypesThatNeedAToken(): iterable
    {
        yield 'Anthropic' => [AiProviderTypeEnum::Anthropic, 'https://api.anthropic.com'];

        yield 'OpenAI' => [AiProviderTypeEnum::OpenAi, 'https://api.openai.com'];

        yield 'Mistral' => [AiProviderTypeEnum::Mistral, 'https://api.mistral.ai'];

        yield 'Google' => [AiProviderTypeEnum::Google, 'https://generativelanguage.googleapis.com'];

        yield 'Bedrock' => [AiProviderTypeEnum::Bedrock, 'https://bedrock-mantle.us-east-1.api.aws'];
    }

    #[DataProvider('provideTypesThatNeedAToken')]
    public function testAHostedProviderCanNotBeCreatedWithoutAToken(AiProviderTypeEnum $type, string $endpointUrl): void
    {
        $this->expectException(InvalidAiProviderConfigurationException::class);
        $this->expectExceptionMessage(sprintf("An API token is required for providers of type '%s'.", $type->value));

        AiProvider::create(
            name: new AiProviderName('Hosted'),
            type: $type,
            endpointUrl: new EndpointUrl($endpointUrl),
            apiToken: null,
            defaultModel: new ModelName('a-model'),
            fastModel: null,
            description: null,
            isActivated: false,
        );
    }

    public function testACuratedProviderIsOnlyReachedAtItsOfficialEndpoint(): void
    {
        $this->expectException(InvalidAiProviderConfigurationException::class);

        $this->createdAiProvider(AiProviderTypeEnum::Anthropic, 'https://llm.example.org');
    }

    public function testABedrockProviderIsOnlyReachedAtAMantleEndpoint(): void
    {
        $this->createdAiProvider(AiProviderTypeEnum::Bedrock, 'https://bedrock-mantle.eu-west-3.api.aws');

        $this->expectException(InvalidAiProviderConfigurationException::class);

        $this->createdAiProvider(AiProviderTypeEnum::Bedrock, 'https://llm.example.org');
    }

    public function testAStoredProviderLoadsEvenWhenItsEndpointIsNoLongerAccepted(): void
    {
        $aiProvider = $this->aiProvider(AiProviderTypeEnum::Anthropic, 'https://llm.example.org');

        self::assertSame('https://llm.example.org', $aiProvider->endpointUrl()->value);
    }

    public function testAProviderIsNotCreatedForAMetadataService(): void
    {
        $this->expectException(InvalidAiProviderConfigurationException::class);

        $this->createdAiProvider(AiProviderTypeEnum::OpenAiCompatible, 'http://169.254.169.254');
    }

    public function testActivation(): void
    {
        $aiProvider = $this->aiProvider();

        $aiProvider->deactivate();
        self::assertFalse($aiProvider->isActivated());

        $aiProvider->activate();
        self::assertTrue($aiProvider->isActivated());
    }

    public function testActivatingAProviderWhoseStoredEndpointTheRulesRefuseThrowsAndKeepsItDisabled(): void
    {
        $aiProvider = $this->aiProvider(AiProviderTypeEnum::OpenAiCompatible, 'http://169.254.169.254');
        $aiProvider->deactivate();

        try {
            $aiProvider->activate();
            self::fail('A refused endpoint must not be enabled.');
        } catch (InvalidAiProviderConfigurationException) {
            self::assertFalse($aiProvider->isActivated());
        }
    }

    public function testActivatingAFixedEndpointTypeWithAStaleStoredEndpointWorks(): void
    {
        $aiProvider = $this->aiProvider(AiProviderTypeEnum::Anthropic, 'https://llm.example.org');
        $aiProvider->deactivate();

        $aiProvider->activate();

        self::assertTrue($aiProvider->isActivated());
        self::assertSame('https://api.anthropic.com', $aiProvider->usableEndpoint()->value);
    }

    private function createdAiProvider(AiProviderTypeEnum $type, string $endpointUrl): AiProvider
    {
        return AiProvider::create(
            name: new AiProviderName('A provider'),
            type: $type,
            endpointUrl: new EndpointUrl($endpointUrl),
            apiToken: new StoredApiToken('a-token'),
            defaultModel: new ModelName('a-model'),
            fastModel: null,
            description: null,
            isActivated: false,
        );
    }

    private function aiProvider(
        AiProviderTypeEnum $type = AiProviderTypeEnum::OpenAiCompatible,
        string $endpointUrl = 'http://ollama.internal:11434',
    ): AiProvider {
        return new AiProvider(
            id: new AiProviderId(1),
            name: new AiProviderName('Local Ollama'),
            type: $type,
            endpointUrl: new EndpointUrl($endpointUrl),
            apiToken: new StoredApiToken('stored-token'),
            defaultModel: new ModelName('llama3'),
            fastModel: null,
            description: null,
            isActivated: true,
        );
    }
}
