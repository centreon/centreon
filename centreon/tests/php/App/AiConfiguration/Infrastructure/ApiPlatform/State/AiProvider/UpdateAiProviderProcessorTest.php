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

namespace Tests\App\AiConfiguration\Infrastructure\ApiPlatform\State\AiProvider;

final class UpdateAiProviderProcessorTest extends AiProviderApiTestCase
{
    public function testUserWithoutPermissionReturns403(): void
    {
        $this->login();
        $id = $this->createProvider('Anthropic production');
        $this->logout();

        $this->login(self::USER_WITHOUT_RIGHTS);
        $this->request('PATCH', self::ENDPOINT . '/' . $id, [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['name' => 'Renamed'],
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testPatchWithoutTokenUpdatesConfiguration(): void
    {
        $this->login();

        $id = $this->createProvider('Anthropic production');

        $response = $this->request('PATCH', self::ENDPOINT . '/' . $id, [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['name' => 'Anthropic renamed', 'default_model' => 'claude-opus-4-8'],
        ]);

        self::assertResponseIsSuccessful();
        self::assertJsonContains([
            'name' => 'Anthropic renamed',
            'default_model' => 'claude-opus-4-8',
        ]);
        self::assertArrayNotHasKey('api_token', $response->toArray());
    }

    public function testPatchChangesOnlyTheGivenReasoningSetting(): void
    {
        $this->login();

        $id = $this->createProvider('Anthropic production');

        $this->request('PATCH', self::ENDPOINT . '/' . $id, [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['fast_model_reasoning' => 'default'],
        ]);

        self::assertResponseIsSuccessful();
        self::assertJsonContains(['default_model_reasoning' => 'minimal', 'fast_model_reasoning' => 'default']);

        $this->request('PATCH', self::ENDPOINT . '/' . $id, [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['default_model_reasoning' => 'default', 'fast_model_reasoning' => 'default'],
        ]);

        self::assertResponseIsSuccessful();
        self::assertJsonContains(['default_model_reasoning' => 'default', 'fast_model_reasoning' => 'default']);

        // a PATCH without the settings keeps them, rather than resetting them to minimal
        $this->request('PATCH', self::ENDPOINT . '/' . $id, [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['name' => 'Anthropic renamed'],
        ]);

        self::assertResponseIsSuccessful();
        self::assertJsonContains(['default_model_reasoning' => 'default', 'fast_model_reasoning' => 'default']);

        $this->request('GET', self::ENDPOINT . '/' . $id);

        self::assertResponseIsSuccessful();
        self::assertJsonContains([
            'name' => 'Anthropic renamed',
            'default_model_reasoning' => 'default',
            'fast_model_reasoning' => 'default',
        ]);
    }

    public function testPatchWithAnUnknownReasoningSettingIsRejected(): void
    {
        $this->login();

        $id = $this->createProvider('Anthropic production');

        $response = $this->request('PATCH', self::ENDPOINT . '/' . $id, [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['default_model_reasoning' => 'high'],
        ]);

        self::assertContains($response->getStatusCode(), [400, 422]);
    }

    public function testPatchCuratedProviderIgnoresCustomEndpoint(): void
    {
        $this->login();

        $id = $this->createProvider('Anthropic production');

        $this->request('PATCH', self::ENDPOINT . '/' . $id, [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['endpoint_url' => 'https://llm-gateway.example.com'],
        ]);

        self::assertResponseIsSuccessful();
        self::assertJsonContains([
            'endpoint_url' => 'https://api.anthropic.com',
        ]);
    }

    public function testPatchIgnoresAnotherType(): void
    {
        $this->login();

        $id = $this->createProvider('Anthropic production');

        $this->request('PATCH', self::ENDPOINT . '/' . $id, [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['type' => 'openai_compatible', 'endpoint_url' => 'https://llm-gateway.example.com'],
        ]);

        self::assertResponseIsSuccessful();
        self::assertJsonContains([
            'type' => 'anthropic',
            'endpoint_url' => 'https://api.anthropic.com',
        ]);

        $response = $this->request('GET', self::ENDPOINT . '/' . $id);
        self::assertSame('anthropic', $response->toArray()['type']);
    }

    public function testPatchEndpointWithoutTokenReturns422(): void
    {
        $this->login();

        $id = $this->createProvider('Local gateway', 'openai_compatible', 'https://llm-gateway.example.com');

        $this->request('PATCH', self::ENDPOINT . '/' . $id, [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['endpoint_url' => 'https://other-gateway.example.com'],
        ]);

        self::assertResponseStatusCodeSame(422);
        // nothing changed: a token is never lost by being left out
        $this->request('GET', self::ENDPOINT . '/' . $id);
        self::assertJsonContains(['endpoint_url' => 'https://llm-gateway.example.com', 'has_api_token' => true]);
    }

    public function testTheTokenCanBeRemovedWithoutChangingTheEndpoint(): void
    {
        $this->login();

        $id = $this->createProvider('Local gateway', 'openai_compatible', 'https://llm-gateway.example.com');

        $this->request('PATCH', self::ENDPOINT . '/' . $id, [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['remove_api_token' => true],
        ]);
        self::assertResponseIsSuccessful();

        $this->request('GET', self::ENDPOINT . '/' . $id);
        self::assertJsonContains(['endpoint_url' => 'https://llm-gateway.example.com', 'has_api_token' => false]);
    }

    public function testTheTokenOfAServerThatNeedsNoneIsRemovedOnRequest(): void
    {
        $this->login();

        $id = $this->createProvider('Local gateway', 'openai_compatible', 'https://llm-gateway.example.com');

        $this->request('PATCH', self::ENDPOINT . '/' . $id, [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['endpoint_url' => 'http://ollama.internal:11434', 'remove_api_token' => true],
        ]);
        self::assertResponseIsSuccessful();
        self::assertJsonContains(['has_api_token' => false]);

        // read back from the database
        $this->request('GET', self::ENDPOINT . '/' . $id);
        self::assertJsonContains(['endpoint_url' => 'http://ollama.internal:11434', 'has_api_token' => false]);
    }

    public function testPatchingHasApiTokenDoesNotRemoveTheToken(): void
    {
        $this->login();

        $id = $this->createProvider('Local gateway', 'openai_compatible', 'https://llm-gateway.example.com');

        $this->request('PATCH', self::ENDPOINT . '/' . $id, [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['has_api_token' => false],
        ]);

        $this->request('GET', self::ENDPOINT . '/' . $id);
        self::assertJsonContains(['has_api_token' => true]);
    }

    public function testTheTokenOfAHostedProviderCanNotBeRemoved(): void
    {
        $this->login();

        $id = $this->createProvider('Anthropic production');

        $this->request('PATCH', self::ENDPOINT . '/' . $id, [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['remove_api_token' => true],
        ]);

        self::assertResponseStatusCodeSame(422);
        $this->request('GET', self::ENDPOINT . '/' . $id);
        self::assertJsonContains(['has_api_token' => true]);
    }

    public function testPatchUnknownProviderReturns404(): void
    {
        $this->login();

        $this->request('PATCH', self::ENDPOINT . '/999999', [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['name' => 'Renamed'],
        ]);

        self::assertResponseStatusCodeSame(404);
    }

    public function testPatchToExistingNameReturns409(): void
    {
        $this->login();

        $this->createProvider('Anthropic production');
        $secondId = $this->createProvider('Mistral fallback', type: 'mistral');

        $this->request('PATCH', self::ENDPOINT . '/' . $secondId, [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['name' => 'Anthropic production'],
        ]);

        self::assertResponseStatusCodeSame(409);
    }

    public function testPatchDisablesTheActivatedProvider(): void
    {
        $this->login();

        $id = $this->createProvider('Anthropic production');

        $this->request('PATCH', self::ENDPOINT . '/' . $id, [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['is_activated' => false],
        ]);

        self::assertResponseIsSuccessful();
        self::assertJsonContains(['is_activated' => false]);
    }

    public function testPatchMovesActivationToAnotherProvider(): void
    {
        $this->login();

        $firstId = $this->createProvider('Anthropic production');
        $secondId = $this->createProvider('Mistral fallback', type: 'mistral');

        $this->request('PATCH', self::ENDPOINT . '/' . $secondId, [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['is_activated' => true],
        ]);

        self::assertResponseIsSuccessful();
        self::assertJsonContains(['is_activated' => true]);

        $response = $this->request('GET', self::ENDPOINT . '/' . $firstId);
        self::assertFalse($response->toArray()['is_activated']);
    }

    public function testPatchWithOnlyTheNameKeepsEveryOtherField(): void
    {
        $this->login();
        $id = $this->configuredProvider('Anthropic production');

        $this->request('PATCH', self::ENDPOINT . '/' . $id, [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['name' => 'Anthropic renamed'],
        ]);

        self::assertResponseIsSuccessful();
        $this->assertConfiguredProviderIsKept($id, name: 'Anthropic renamed', isActivated: true);
    }

    public function testPatchWithOnlyTheActivationKeepsEveryOtherField(): void
    {
        $this->login();
        $id = $this->configuredProvider('Anthropic production');

        $this->request('PATCH', self::ENDPOINT . '/' . $id, [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['is_activated' => false],
        ]);

        self::assertResponseIsSuccessful();
        $this->assertConfiguredProviderIsKept($id, name: 'Anthropic production', isActivated: false);
    }

    public function testPatchWithCamelCaseKeysAppliesThem(): void
    {
        $this->login();
        $id = $this->createProvider('Anthropic production');

        foreach ([['isActivated', false], ['is_Activated', true], ['isActivated', false]] as [$key, $isActivated]) {
            $this->request('PATCH', self::ENDPOINT . '/' . $id, [
                'headers' => ['Content-Type' => 'application/merge-patch+json'],
                'json' => [$key => $isActivated],
            ]);

            self::assertResponseIsSuccessful();
            $this->request('GET', self::ENDPOINT . '/' . $id);
            self::assertJsonContains(['is_activated' => $isActivated]);
        }
    }

    public function testPatchWithACamelCaseEndpointAppliesIt(): void
    {
        $this->login();
        $id = $this->createProvider('Local gateway', 'openai_compatible', 'https://llm-gateway.example.com');

        $this->request('PATCH', self::ENDPOINT . '/' . $id, [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['endpointUrl' => 'https://other-gateway.example.com', 'api_token' => 'a-new-token'],
        ]);

        self::assertResponseIsSuccessful();
        $this->request('GET', self::ENDPOINT . '/' . $id);
        self::assertJsonContains(['endpoint_url' => 'https://other-gateway.example.com']);
    }

    private function configuredProvider(string $name): int
    {
        $response = $this->request('POST', self::ENDPOINT, [
            'json' => [
                'name' => $name,
                'type' => 'anthropic',
                'api_token' => 'a-very-secret-token',
                'default_model' => 'claude-sonnet-4-6',
                'fast_model' => 'claude-haiku-4-5',
                'default_model_reasoning' => 'default',
                'fast_model_reasoning' => 'default',
                'description' => 'The production provider',
                'is_activated' => true,
                'currency' => 'EUR',
                'price_default_input' => 3,
                'price_default_output' => 15,
                'price_fast_input' => 0.8,
                'price_fast_output' => 4,
                'limit_daily' => 10,
                'limit_monthly' => 200,
            ],
        ]);
        self::assertResponseStatusCodeSame(201);

        /** @var array{id: int} $content */
        $content = $response->toArray();

        return $content['id'];
    }

    private function assertConfiguredProviderIsKept(int $id, string $name, bool $isActivated): void
    {
        $response = $this->request('GET', self::ENDPOINT . '/' . $id);

        self::assertResponseIsSuccessful();
        self::assertJsonContains([
            'name' => $name,
            'type' => 'anthropic',
            'endpoint_url' => 'https://api.anthropic.com',
            'default_model' => 'claude-sonnet-4-6',
            'fast_model' => 'claude-haiku-4-5',
            'default_model_reasoning' => 'default',
            'fast_model_reasoning' => 'default',
            'description' => 'The production provider',
            'is_activated' => $isActivated,
            'has_api_token' => true,
            'currency' => 'EUR',
            'price_default_input' => 3,
            'price_default_output' => 15,
            'price_fast_input' => 0.8,
            'price_fast_output' => 4,
            'limit_daily' => 10,
            'limit_monthly' => 200,
        ]);
        self::assertArrayNotHasKey('api_token', $response->toArray());
    }
}
