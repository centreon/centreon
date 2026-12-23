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

namespace Tests\App\AiAssistance\Infrastructure\ApiPlatform\State;

use App\AiAssistance\Application\Command\ExplainResourceCommand;
use App\AiConfiguration\Domain\Model\AiProvider\AiProvider;
use App\AiConfiguration\Domain\Model\AiProvider\AiProviderName;
use App\AiConfiguration\Domain\Model\AiProvider\AiProviderTypeEnum;
use App\AiConfiguration\Domain\Model\AiProvider\Billing;
use App\AiConfiguration\Domain\Model\AiProvider\Currency;
use App\AiConfiguration\Domain\Model\AiProvider\EndpointUrl;
use App\AiConfiguration\Domain\Model\AiProvider\ModelName;
use App\AiConfiguration\Domain\Model\AiProvider\Pricing;
use App\AiConfiguration\Domain\Model\AiProvider\StoredApiToken;
use App\AiConfiguration\Domain\Model\AiProvider\TierPricing;
use App\AiConfiguration\Infrastructure\Dbal\DbalAiProviderRepository;
use App\AiConfiguration\Infrastructure\Dbal\DbalAiProviderUsageRepository;
use Doctrine\DBAL\Connection;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * A provider call is recorded in the usage log end to end, and the record
 * survives the failure of the request that made the call.
 */
final class UsageRecordingTest extends AiAssistanceApiTestCase
{
    private const ENDPOINT = '/api/ai/resource-explanation';
    private const PAYLOAD = [
        'name' => 'Ping',
        'resource_type' => 'service',
        'status' => 'CRITICAL',
        'information' => 'CRITICAL - Packet loss = 100%',
    ];

    /**
     * @return iterable<string, array{string, array<string, mixed>, string}>
     */
    public static function provideAssistanceEndpoints(): iterable
    {
        yield 'resource explanation' => ['/api/ai/resource-explanation', self::PAYLOAD, 'resource_explanation'];

        yield 'graph explanation' => ['/api/ai/graph-explanation', [
            'name' => 'Ping',
            'resource_type' => 'service',
            'time_range' => 'the last 24 hours',
            'metrics' => [
                ['name' => 'Round-Trip-Time Average (ms)', 'unit' => 'ms', 'minimum' => 2, 'maximum' => 12, 'average' => 6.5, 'current' => 5],
            ],
        ], 'performance_graph_explanation'];

        yield 'alert correlation' => ['/api/ai/alert-correlation', [
            'resources' => [
                ['name' => 'Ping', 'resource_type' => 'service', 'status' => 'CRITICAL'],
                ['name' => 'Disk', 'resource_type' => 'service', 'status' => 'WARNING'],
            ],
        ], 'alert_correlation'];

        yield 'incident summary' => ['/api/ai/incident-summary', [
            'name' => 'Ping',
            'resource_type' => 'service',
            'status' => 'CRITICAL',
            'since' => '2026-06-11T10:00:00+02:00',
            'is_truncated' => false,
            'events' => [
                ['date' => '2026-06-12T08:00:00+02:00', 'type' => 'status_change', 'content' => 'Packet loss = 100%', 'status' => 'CRITICAL'],
            ],
        ], 'incident_summary'];

        yield 'resource filter' => ['/api/ai/resource-filter', ['prompt' => 'critical services'], 'resource_filter'];
    }

    public function testAnAnswerIsReturnedAndItsUsageRecorded(): void
    {
        $id = $this->addActivatedProvider();
        $this->useProviderAnswering('## What this means');
        $this->login();

        $this->request('POST', self::ENDPOINT, ['json' => self::PAYLOAD]);

        self::assertResponseIsSuccessful();
        self::assertJsonContains(['explanation' => '## What this means', 'model' => 'a-model', 'truncated' => false]);
        $this->assertOneUsageRowRecorded($id, 'resource_explanation');
    }

    public function testAnAnswerCutAtMaxTokensIsFlaggedTruncated(): void
    {
        $id = $this->addActivatedProvider();
        $this->useProviderAnswering('## What this', finishReason: 'length');
        $this->login();

        $this->request('POST', self::ENDPOINT, ['json' => self::PAYLOAD]);

        self::assertResponseIsSuccessful();
        self::assertJsonContains(['explanation' => '## What this', 'truncated' => true]);
        $this->assertOneUsageRowRecorded($id, 'resource_explanation');
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideAssistanceEndpoints')]
    public function testAnEmptyAnswerFailsButItsUsageIsStillRecorded(string $endpoint, array $payload, string $feature): void
    {
        $id = $this->addActivatedProvider();
        $this->useProviderAnswering('');
        $this->login();

        $this->request('POST', $endpoint, ['json' => $payload]);

        self::assertResponseStatusCodeSame(502);
        // the tokens were billed: the usage row is not rolled back with the request
        $this->assertOneUsageRowRecorded($id, $feature);
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideAssistanceEndpoints')]
    public function testARefusalFailsButItsUsageIsStillRecorded(string $endpoint, array $payload, string $feature): void
    {
        $id = $this->addActivatedProvider();
        $this->useProviderAnswering('', refusal: 'I can not help with that.');
        $this->login();

        $this->request('POST', $endpoint, ['json' => $payload]);

        self::assertResponseStatusCodeSame(502);
        $this->assertOneUsageRowRecorded($id, $feature);
    }

    public function testARefusalIsLoggedByTheBusAsAFailedCommandAfterItsCommit(): void
    {
        $this->addActivatedProvider();
        $this->useProviderAnswering('', refusal: 'I can not help with that.');
        $logs = new TestHandler();
        $logger = self::getContainer()->get('monolog.logger');
        self::assertInstanceOf(Logger::class, $logger);
        $logger->pushHandler($logs);
        $this->login();

        $this->request('POST', self::ENDPOINT, ['json' => self::PAYLOAD]);

        self::assertResponseStatusCodeSame(502);
        $failures = array_values(array_filter(
            $logs->getRecords(),
            static fn (LogRecord $record): bool => str_starts_with($record->message, 'Failed to handle command.bus '),
        ));
        self::assertCount(1, $failures);
        self::assertSame(Level::Warning, $failures[0]->level);
        self::assertSame(ExplainResourceCommand::class, $failures[0]->context['handler_message']);
        $carried = array_values(array_filter(
            $logs->getRecords(),
            static fn (LogRecord $record): bool => $record->message === 'Command.bus ' . ExplainResourceCommand::class
                . ' failed after its handler returned: this dispatch did not roll its writes back',
        ));
        self::assertCount(1, $carried);
        self::assertSame(Level::Info, $carried[0]->level);
    }

    /**
     * Added through the repository: the kernel is rebooted between two
     * requests, which would drop the HTTP client swapped in below.
     */
    private function addActivatedProvider(): int
    {
        /** @var DbalAiProviderRepository $repository */
        $repository = self::getContainer()->get(DbalAiProviderRepository::class);
        $aiProvider = new AiProvider(
            id: null,
            name: new AiProviderName('Metered provider'),
            type: AiProviderTypeEnum::OpenAiCompatible,
            endpointUrl: new EndpointUrl('https://203.0.113.10'),
            apiToken: new StoredApiToken('a-token'),
            defaultModel: new ModelName('a-model'),
            fastModel: null,
            description: null,
            isActivated: true,
            billing: new Billing(
                currency: new Currency('USD'),
                pricing: new Pricing(new TierPricing(3.0, 15.0)),
            ),
        );
        $repository->add($aiProvider);

        return $aiProvider->id()->value;
    }

    private function useProviderAnswering(string $content, string $finishReason = 'stop', ?string $refusal = null): void
    {
        $body = json_encode([
            'model' => 'a-model',
            'choices' => [['message' => ['role' => 'assistant', 'content' => $content, 'refusal' => $refusal], 'finish_reason' => $finishReason]],
            'usage' => ['prompt_tokens' => 200_000, 'completion_tokens' => 100_000],
        ], \JSON_THROW_ON_ERROR);

        self::getContainer()->set(
            'http_client',
            new MockHttpClient(new MockResponse($body, ['response_headers' => ['content-type' => 'application/json']])),
        );
    }

    private function assertOneUsageRowRecorded(int $aiProviderId, string $feature): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        /** @var list<array{feature: string, input_tokens: int|string, output_tokens: int|string, cost: float|string, currency: string}> $rows */
        $rows = $connection->fetchAllAssociative(
            'SELECT feature, input_tokens, output_tokens, cost, currency FROM '
                . DbalAiProviderUsageRepository::TABLE_NAME . ' WHERE ai_provider_id = :id',
            ['id' => $aiProviderId],
        );

        self::assertCount(1, $rows);
        self::assertSame($feature, $rows[0]['feature']);
        self::assertSame(200_000, (int) $rows[0]['input_tokens']);
        self::assertSame(100_000, (int) $rows[0]['output_tokens']);
        // 200k input tokens at 3 and 100k output tokens at 15 per million
        self::assertEqualsWithDelta(2.1, (float) $rows[0]['cost'], 0.000001);
        self::assertSame('USD', $rows[0]['currency']);
    }
}
