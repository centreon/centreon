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

use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProvider;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderName;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderTypeEnum;
use App\AiConfiguration\Domain\Aggregate\AiProvider\EndpointUrl;
use App\AiConfiguration\Domain\Aggregate\AiProvider\ModelName;
use App\AiConfiguration\Domain\Aggregate\AiProvider\StoredApiToken;
use App\AiConfiguration\Domain\Repository\AiProviderRepository;
use Doctrine\DBAL\Driver\AbstractException;
use Doctrine\DBAL\Exception\DeadlockException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\App\AiConfiguration\Infrastructure\Double\FakeAiProviderRepository;

/**
 * A write that loses a deadlock answers a generic 409 that does not quote the database message.
 */
final class AiProviderConcurrentUpdateTest extends AiProviderApiTestCase
{
    /**
     * @param array{headers?: array<string, mixed>, ...<string, mixed>} $options
     */
    #[DataProvider('provideWrites')]
    public function testADeadlockOnAWriteReturns409WithAGenericMessage(string $method, string $path, array $options): void
    {
        $repository = new FakeAiProviderRepository();
        $repository->add(new AiProvider(
            id: null,
            name: new AiProviderName('Anthropic production'),
            type: AiProviderTypeEnum::Anthropic,
            endpointUrl: new EndpointUrl('https://api.anthropic.com'),
            apiToken: new StoredApiToken('a-token'),
            defaultModel: new ModelName('claude-sonnet-4-6'),
            fastModel: null,
            description: null,
            isActivated: true,
        ));
        $repository->writeFailure = new DeadlockException(
            new class (
                'SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction',
                '40001',
                1213,
            ) extends AbstractException {
            },
            null,
        );
        // Swapped in before the one request of the test: the kernel is rebooted between two requests.
        self::getContainer()->set(AiProviderRepository::class, $repository);
        $this->login();

        $response = $this->request($method, self::ENDPOINT . $path, $options);

        self::assertResponseStatusCodeSame(409);
        $body = $response->getContent(false);
        self::assertStringContainsString('Another change was in progress at the same time: try again.', $body);
        // Not 'Deadlock' alone: the debug trace names this test method.
        self::assertStringNotContainsString('Deadlock found when trying to get lock', $body);
        self::assertStringNotContainsString('SQLSTATE', $body);
    }

    /**
     * @return iterable<string, array{string, string, array{headers?: array<string, mixed>, ...<string, mixed>}}>
     */
    public static function provideWrites(): iterable
    {
        yield 'create' => ['POST', '', ['json' => [
            'name' => 'Mistral fallback',
            'type' => 'mistral',
            'api_token' => 'a-token',
            'default_model' => 'mistral-small-latest',
        ]]];

        yield 'update' => ['PATCH', '/1', [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['default_model' => 'claude-opus-4-8'],
        ]];
    }
}
