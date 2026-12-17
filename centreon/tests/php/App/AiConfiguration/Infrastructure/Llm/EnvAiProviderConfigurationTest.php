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

use App\AiConfiguration\Infrastructure\Llm\EnvAiProviderConfiguration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Tests\App\AiConfiguration\Infrastructure\Double\RecordingLogger;

final class EnvAiProviderConfigurationTest extends TestCase
{
    /**
     * @return iterable<string, array{string|null, string|null, string|null}>
     */
    public static function provideIncompleteOrInvalidValues(): iterable
    {
        yield 'no value' => [null, null, null];

        yield 'no endpoint URL' => [null, 'a-model', 'a-token'];

        yield 'no model' => ['https://llm.example.org', null, 'a-token'];

        yield 'no API token' => ['https://llm.example.org', 'a-model', null];

        yield 'empty endpoint URL' => ['', 'a-model', 'a-token'];

        yield 'empty model' => ['https://llm.example.org', '', 'a-token'];

        yield 'empty API token' => ['https://llm.example.org', 'a-model', ''];

        yield 'endpoint URL that is not http' => ['ftp://x', 'a-model', 'a-token'];
    }

    #[DataProvider('provideIncompleteOrInvalidValues')]
    public function testItIsNotConfiguredWhenAValueIsMissingOrInvalid(
        ?string $endpointUrl,
        ?string $model,
        ?string $apiToken,
    ): void {
        $configuration = new EnvAiProviderConfiguration($endpointUrl, $model, $apiToken, new NullLogger());

        self::assertNull($configuration->connection());
        self::assertFalse($configuration->isConfigured());
    }

    public function testItIsConfiguredWhenEveryValueIsValid(): void
    {
        $configuration = new EnvAiProviderConfiguration('https://llm.example.org', 'a-model', 'a-token', new NullLogger());

        self::assertTrue($configuration->isConfigured());

        $connection = $configuration->connection();
        self::assertNotNull($connection);
        [$endpointUrl, $model, $apiToken] = $connection;
        self::assertSame('https://llm.example.org', $endpointUrl->value);
        self::assertSame('a-model', $model->value);
        self::assertSame('a-token', $apiToken->value);
    }

    public function testAnUnsetOrEmptyVariableIsNotLogged(): void
    {
        $logger = new RecordingLogger();

        self::assertNull(new EnvAiProviderConfiguration(null, '', 'a-token', $logger)->connection());
        self::assertNull(new EnvAiProviderConfiguration('https://llm.example.org', 'a-model', '', $logger)->connection());

        self::assertSame([], $logger->records);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function provideInvalidVariables(): iterable
    {
        yield 'endpoint URL that is not http' => ['ftp://x', 'a-model', 'a-token', 'AI_PROVIDER_ENDPOINT_URL'];

        yield 'endpoint URL with credentials' => ['https://user:pass@llm.example.org', 'a-model', 'a-token', 'AI_PROVIDER_ENDPOINT_URL'];

        yield 'model that is too long' => ['https://llm.example.org', str_repeat('m', 256), 'a-token', 'AI_PROVIDER_MODEL'];

        yield 'API token that is too long' => ['https://llm.example.org', 'a-model', str_repeat('t', 4097), 'AI_PROVIDER_API_TOKEN'];
    }

    #[DataProvider('provideInvalidVariables')]
    public function testAnInvalidVariableIsLoggedAtErrorWithoutItsValue(
        string $endpointUrl,
        string $model,
        string $apiToken,
        string $variable,
    ): void {
        $logger = new RecordingLogger();

        self::assertNull(new EnvAiProviderConfiguration($endpointUrl, $model, $apiToken, $logger)->connection());

        self::assertCount(1, $logger->records);
        self::assertSame('error', $logger->records[0]['level']);
        self::assertSame($variable, $logger->records[0]['context']['variable']);
        self::assertStringContainsString($variable, $logger->messages[0]);
        $logged = $logger->messages[0] . json_encode($logger->records, \JSON_THROW_ON_ERROR);
        foreach ([$endpointUrl, $model, $apiToken] as $value) {
            self::assertStringNotContainsString($value, $logged);
        }
    }

    public function testTheTokenNeverReachesTheLogContext(): void
    {
        $logger = new RecordingLogger();

        // every variable invalid at once, the token among them
        new EnvAiProviderConfiguration('ftp://x', str_repeat('m', 256), str_repeat('secret-token', 400), $logger)->connection();

        self::assertCount(3, $logger->records);
        self::assertStringNotContainsString('secret-token', json_encode($logger->records, \JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('secret-token', implode("\n", $logger->messages));
    }
}
