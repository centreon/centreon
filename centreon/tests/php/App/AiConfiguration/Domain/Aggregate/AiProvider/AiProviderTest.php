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
use App\AiConfiguration\Domain\Aggregate\AiProvider\ReasoningModeEnum;
use App\AiConfiguration\Domain\Aggregate\AiProvider\StoredApiToken;
use App\AiConfiguration\Domain\Exception\AiProviderCanNotBeUpdatedException;
use App\AiConfiguration\Domain\Exception\InvalidAiProviderConfigurationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AiProviderTest extends TestCase
{
    public function testRetargetingKeepsTheTokenForTheSameEndpoint(): void
    {
        $aiProvider = $this->aiProvider();

        // a trailing slash does not change the target
        $aiProvider->retarget(new EndpointUrl('http://ollama.internal:11434/'), null);

        self::assertSame('stored-token', $aiProvider->apiToken()?->value);
        self::assertSame('http://ollama.internal:11434/', $aiProvider->endpointUrl()->value);
    }

    public function testRetargetingToAnotherEndpointRequiresANewTokenForATypeThatNeedsOne(): void
    {
        $aiProvider = $this->aiProvider(AiProviderTypeEnum::Bedrock, 'https://bedrock-mantle.us-east-1.api.aws');

        $this->expectException(AiProviderCanNotBeUpdatedException::class);

        $aiProvider->retarget(new EndpointUrl('https://bedrock-mantle.eu-west-1.api.aws'), null);
    }

    public function testRetargetingAServerThatMayNeedNoTokenStillRequiresANewOneOrItsRemoval(): void
    {
        $aiProvider = $this->aiProvider();

        // a token is never lost because it was left out
        $this->expectException(AiProviderCanNotBeUpdatedException::class);

        $aiProvider->retarget(new EndpointUrl('https://attacker.example.org'), null);
    }

    public function testTheTokenOfAServerThatMayNeedNoneCanBeRemoved(): void
    {
        $aiProvider = $this->aiProvider();

        $aiProvider->retarget(new EndpointUrl('https://other.example.org'), null, removeApiToken: true);

        self::assertNull($aiProvider->apiToken());
        self::assertSame('https://other.example.org', $aiProvider->endpointUrl()->value);
    }

    public function testAHostedProviderWithoutATokenCanStillBeEditedOnItsEndpoint(): void
    {
        $aiProvider = new AiProvider(
            id: new AiProviderId(1),
            name: new AiProviderName('Bedrock, edited by hand'),
            type: AiProviderTypeEnum::Bedrock,
            endpointUrl: new EndpointUrl('https://bedrock-mantle.us-east-1.api.aws'),
            apiToken: null,
            defaultModel: new ModelName('a-model'),
            fastModel: null,
            description: null,
            isActivated: true,
        );

        $aiProvider->retarget(new EndpointUrl('https://bedrock-mantle.us-east-1.api.aws'), null);

        self::assertNull($aiProvider->apiToken());
    }

    public function testAHostedProviderWithoutATokenCanMoveWithANewOne(): void
    {
        $aiProvider = new AiProvider(
            id: new AiProviderId(1),
            name: new AiProviderName('Bedrock, edited by hand'),
            type: AiProviderTypeEnum::Bedrock,
            endpointUrl: new EndpointUrl('https://bedrock-mantle.us-east-1.api.aws'),
            apiToken: null,
            defaultModel: new ModelName('a-model'),
            fastModel: null,
            description: null,
            isActivated: true,
        );

        $aiProvider->retarget(new EndpointUrl('https://bedrock-mantle.eu-west-1.api.aws'), new StoredApiToken('new-token'));

        self::assertSame('new-token', $aiProvider->apiToken()?->value);
        self::assertSame('https://bedrock-mantle.eu-west-1.api.aws', $aiProvider->endpointUrl()->value);
    }

    public function testAServerWithoutATokenCanBeMovedToAnotherEndpoint(): void
    {
        $aiProvider = new AiProvider(
            id: new AiProviderId(1),
            name: new AiProviderName('Local Ollama'),
            type: AiProviderTypeEnum::OpenAiCompatible,
            endpointUrl: new EndpointUrl('http://ollama-a.internal:11434'),
            apiToken: null,
            defaultModel: new ModelName('llama3'),
            fastModel: null,
            description: null,
            isActivated: true,
        );

        $aiProvider->retarget(new EndpointUrl('http://ollama-b.internal:11434'), null);

        self::assertSame('http://ollama-b.internal:11434', $aiProvider->endpointUrl()->value);
        self::assertNull($aiProvider->apiToken());
    }

    public function testTheTokenCanBeRemovedWithoutChangingTheEndpoint(): void
    {
        $aiProvider = $this->aiProvider();

        $aiProvider->retarget(new EndpointUrl('http://ollama.internal:11434'), null, removeApiToken: true);

        self::assertNull($aiProvider->apiToken());
    }

    public function testRemovingTheTokenIsIgnoredWhenANewOneIsGiven(): void
    {
        $aiProvider = $this->aiProvider();

        $aiProvider->retarget(new EndpointUrl('http://ollama.internal:11434'), new StoredApiToken('new-token'), removeApiToken: true);

        self::assertSame('new-token', $aiProvider->apiToken()?->value);
    }

    public function testTheTokenOfAHostedProviderCanNotBeRemoved(): void
    {
        $aiProvider = $this->aiProvider(AiProviderTypeEnum::Bedrock, 'https://bedrock-mantle.us-east-1.api.aws');

        $this->expectException(InvalidAiProviderConfigurationException::class);

        $aiProvider->retarget(new EndpointUrl('https://bedrock-mantle.us-east-1.api.aws'), null, removeApiToken: true);
    }

    public function testAHostedProviderWithoutATokenCanNotMoveToAnotherEndpoint(): void
    {
        $aiProvider = new AiProvider(
            id: new AiProviderId(1),
            name: new AiProviderName('Bedrock'),
            type: AiProviderTypeEnum::Bedrock,
            endpointUrl: new EndpointUrl('https://bedrock-mantle.us-east-1.api.aws'),
            apiToken: null,
            defaultModel: new ModelName('model'),
            fastModel: null,
            description: null,
            isActivated: false,
        );

        $this->expectException(AiProviderCanNotBeUpdatedException::class);

        $aiProvider->retarget(new EndpointUrl('https://bedrock-mantle.eu-west-1.api.aws'), null);
    }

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

    public function testRetargetingWithANewToken(): void
    {
        $aiProvider = $this->aiProvider();

        $aiProvider->retarget(new EndpointUrl('http://vllm.internal:8000'), new StoredApiToken('new-token'));

        self::assertSame('new-token', $aiProvider->apiToken()?->value);
        self::assertSame('http://vllm.internal:8000', $aiProvider->endpointUrl()->value);
    }

    public function testTheStoredTokenIsOnlyReusedForTheSameTypeAndEndpoint(): void
    {
        $aiProvider = $this->aiProvider();
        $endpointUrl = new EndpointUrl('http://ollama.internal:11434');

        self::assertTrue($aiProvider->canReuseApiTokenFor(AiProviderTypeEnum::OpenAiCompatible, $endpointUrl));
        self::assertFalse($aiProvider->canReuseApiTokenFor(AiProviderTypeEnum::Mistral, $endpointUrl));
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

    public function testAProviderIsNotCreatedForAMetadataService(): void
    {
        $this->expectException(InvalidAiProviderConfigurationException::class);

        $this->createdAiProvider(AiProviderTypeEnum::OpenAiCompatible, 'http://169.254.169.254');
    }

    public function testAStoredProviderLoadsEvenWhenItsEndpointIsNoLongerAccepted(): void
    {
        $aiProvider = $this->aiProvider(AiProviderTypeEnum::Anthropic, 'https://llm.example.org');

        self::assertSame('https://llm.example.org', $aiProvider->endpointUrl()->value);
    }

    public function testRetargetingACuratedProviderElsewhereIsRejected(): void
    {
        $aiProvider = $this->aiProvider(AiProviderTypeEnum::Mistral, 'https://api.mistral.ai');

        $this->expectException(InvalidAiProviderConfigurationException::class);

        $aiProvider->retarget(new EndpointUrl('https://llm.example.org'), new StoredApiToken('new-token'));
    }

    public function testAStoredEndpointNoLongerAcceptedIsKeptWithoutBeingCheckedAgain(): void
    {
        $aiProvider = $this->aiProvider(AiProviderTypeEnum::Anthropic, 'https://llm.example.org');

        $aiProvider->retarget(new EndpointUrl('https://llm.example.org/'), null);

        self::assertSame('stored-token', $aiProvider->apiToken()?->value);
        self::assertSame('https://llm.example.org/', $aiProvider->endpointUrl()->value);
    }

    public function testAnotherEndpointIsStillCheckedWhenTheStoredOneIsNoLongerAccepted(): void
    {
        $aiProvider = $this->aiProvider(AiProviderTypeEnum::Anthropic, 'https://llm.example.org');

        $this->expectException(InvalidAiProviderConfigurationException::class);

        $aiProvider->retarget(new EndpointUrl('https://other.example.org'), new StoredApiToken('new-token'));
    }

    #[DataProvider('storedEndpointsNoLongerAccepted')]
    public function testANewTokenOnAnUnchangedEndpointNoLongerAcceptedIsRefused(AiProviderTypeEnum $type, string $endpointUrl): void
    {
        $aiProvider = $this->aiProvider($type, $endpointUrl);

        try {
            $aiProvider->retarget(new EndpointUrl($endpointUrl), new StoredApiToken('new-token'));
            self::fail('A new token must not go to an endpoint the type does not accept.');
        } catch (InvalidAiProviderConfigurationException) {
            self::assertSame('stored-token', $aiProvider->apiToken()?->value);
        }
    }

    /**
     * @return iterable<string, array{AiProviderTypeEnum, string}>
     */
    public static function storedEndpointsNoLongerAccepted(): iterable
    {
        yield 'an OpenAI-compatible server on the metadata service' => [AiProviderTypeEnum::OpenAiCompatible, 'http://169.254.169.254'];

        yield 'Bedrock outside Mantle' => [AiProviderTypeEnum::Bedrock, 'https://llm.example.org'];

        yield 'a curated provider elsewhere' => [AiProviderTypeEnum::Anthropic, 'https://llm.example.org'];
    }

    public function testAnUnchangedEndpointNoLongerAcceptedStaysOpenToEditsThatSendNoToken(): void
    {
        $aiProvider = $this->aiProvider(AiProviderTypeEnum::Bedrock, 'https://llm.example.org');

        $aiProvider->retarget(new EndpointUrl('https://llm.example.org'), null);

        self::assertSame('https://llm.example.org', $aiProvider->endpointUrl()->value);
    }

    public function testTheTokenOfAnUnchangedEndpointNoLongerAcceptedCanBeRemoved(): void
    {
        $aiProvider = $this->aiProvider(AiProviderTypeEnum::OpenAiCompatible, 'http://169.254.169.254');

        $aiProvider->retarget(new EndpointUrl('http://169.254.169.254'), null, removeApiToken: true);

        self::assertNull($aiProvider->apiToken());
        self::assertSame('http://169.254.169.254', $aiProvider->endpointUrl()->value);
    }

    public function testACuratedProviderKeepsItsTokenForItsOfficialEndpointWhateverIsStored(): void
    {
        $aiProvider = $this->aiProvider(AiProviderTypeEnum::Anthropic, 'https://llm.example.org');

        self::assertTrue($aiProvider->canReuseApiTokenFor(AiProviderTypeEnum::Anthropic, new EndpointUrl('https://api.anthropic.com')));
        self::assertFalse($aiProvider->canReuseApiTokenFor(AiProviderTypeEnum::Mistral, new EndpointUrl('https://api.mistral.ai')));
    }

    public function testACuratedProviderKeepsItsTokenForAStaleStoredEndpoint(): void
    {
        $aiProvider = $this->aiProvider(AiProviderTypeEnum::Anthropic, 'https://llm.example.org');

        self::assertTrue($aiProvider->canReuseApiTokenFor(AiProviderTypeEnum::Anthropic, new EndpointUrl('https://llm.example.org/')));
    }

    public function testACuratedProviderDoesNotKeepItsTokenForAForeignEndpoint(): void
    {
        $aiProvider = $this->aiProvider(AiProviderTypeEnum::Anthropic, 'https://llm.example.org');

        self::assertFalse($aiProvider->canReuseApiTokenFor(AiProviderTypeEnum::Anthropic, new EndpointUrl('https://attacker.example.net')));
    }

    public function testReplacingTheStoredTokenNeedsOneStoredToReplace(): void
    {
        $aiProvider = $this->aiProvider(AiProviderTypeEnum::OpenAiCompatible);
        $aiProvider->retarget($aiProvider->endpointUrl(), null, removeApiToken: true);

        $this->expectException(\InvalidArgumentException::class);

        $aiProvider->replaceStoredToken(new StoredApiToken('secret::vault::configuration/aiProviders/abc::_AI_API_TOKEN'));
    }

    #[DataProvider('storageMovesThatMoveNothing')]
    public function testReplacingTheStoredTokenIsOnlyAStorageMove(?string $moveFirst, string $new): void
    {
        // the provider stores the plain token 'stored-token'
        $aiProvider = $this->aiProvider();
        if ($moveFirst !== null) {
            $aiProvider->replaceStoredToken(new StoredApiToken($moveFirst));
        }

        $this->expectException(\InvalidArgumentException::class);

        $aiProvider->replaceStoredToken(new StoredApiToken($new));
    }

    /**
     * @return iterable<string, array{string|null, string}>
     */
    public static function storageMovesThatMoveNothing(): iterable
    {
        $reference = 'secret::vault::configuration/aiProviders/abc::_AI_API_TOKEN';

        yield 'a vault reference for a vault reference' => [$reference, 'secret::vault::configuration/aiProviders/def::_AI_API_TOKEN'];

        yield 'a plain token for a plain one' => [null, 'plain-two'];
    }

    public function testReplacingTheStoredTokenChecksNothingAndKeepsTheTarget(): void
    {
        $aiProvider = $this->aiProvider(AiProviderTypeEnum::Anthropic, 'https://llm.example.org');

        $aiProvider->replaceStoredToken(new StoredApiToken('secret::vault::configuration/aiProviders/abc::_AI_API_TOKEN'));

        self::assertSame('secret::vault::configuration/aiProviders/abc::_AI_API_TOKEN', $aiProvider->apiToken()?->value);
        self::assertSame('https://llm.example.org', $aiProvider->endpointUrl()->value);
        self::assertSame(AiProviderTypeEnum::Anthropic, $aiProvider->type());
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

    public function testModelsReasonMinimallyByDefault(): void
    {
        foreach ([$this->aiProvider(), $this->createdAiProvider(AiProviderTypeEnum::OpenAi, 'https://api.openai.com')] as $aiProvider) {
            self::assertSame(ReasoningModeEnum::Minimal, $aiProvider->defaultModelReasoning());
            self::assertSame(ReasoningModeEnum::Minimal, $aiProvider->fastModelReasoning());
        }
    }

    public function testTheReasoningSettingsAreSetOnCreation(): void
    {
        $aiProvider = AiProvider::create(
            name: new AiProviderName('A provider'),
            type: AiProviderTypeEnum::Mistral,
            endpointUrl: new EndpointUrl('https://api.mistral.ai'),
            apiToken: new StoredApiToken('a-token'),
            defaultModel: new ModelName('mistral-large-latest'),
            fastModel: new ModelName('mistral-small-latest'),
            description: null,
            isActivated: false,
            defaultModelReasoning: ReasoningModeEnum::Default,
            fastModelReasoning: ReasoningModeEnum::Minimal,
        );

        self::assertSame(ReasoningModeEnum::Default, $aiProvider->defaultModelReasoning());
        self::assertSame(ReasoningModeEnum::Minimal, $aiProvider->fastModelReasoning());
    }

    public function testTheReasoningSettingsChangeWithTheModels(): void
    {
        $aiProvider = $this->aiProvider();

        $aiProvider->changeModels(
            new ModelName('qwen3:32b'),
            new ModelName('qwen3:8b'),
            ReasoningModeEnum::Minimal,
            ReasoningModeEnum::Default,
        );

        self::assertSame('qwen3:32b', $aiProvider->defaultModel()->value);
        self::assertSame('qwen3:8b', $aiProvider->fastModel()?->value);
        self::assertSame(ReasoningModeEnum::Minimal, $aiProvider->defaultModelReasoning());
        self::assertSame(ReasoningModeEnum::Default, $aiProvider->fastModelReasoning());
    }

    public function testTheReasoningModesAreTheContractValues(): void
    {
        self::assertSame(['minimal', 'default'], ReasoningModeEnum::values());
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
