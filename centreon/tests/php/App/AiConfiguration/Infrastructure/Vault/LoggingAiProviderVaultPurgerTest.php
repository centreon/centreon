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

namespace Tests\App\AiConfiguration\Infrastructure\Vault;

use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderId;
use App\AiConfiguration\Domain\Aggregate\AiProvider\StoredApiToken;
use App\AiConfiguration\Infrastructure\Vault\LoggingAiProviderVaultPurger;
use App\Shared\Application\Vault\VaultCredentialWriter;
use PHPUnit\Framework\TestCase;
use Tests\App\Shared\Double\FakeVault;
use Tests\App\Shared\Infrastructure\Legacy\Double\RecordingLogger;

final class LoggingAiProviderVaultPurgerTest extends TestCase
{
    private const FIRST = 'secret::vault::configuration/aiProviders/11111111-1111-4111-8111-111111111111::_AI_API_TOKEN';

    private FakeVault $vault;

    private RecordingLogger $logger;

    private LoggingAiProviderVaultPurger $purger;

    protected function setUp(): void
    {
        $this->vault = new FakeVault();
        $this->logger = new RecordingLogger();
        $this->purger = new LoggingAiProviderVaultPurger($this->vault, new VaultCredentialWriter($this->vault), $this->logger);
    }

    public function testTheEntryIsDeletedWhole(): void
    {
        $this->purger->purge(new StoredApiToken(self::FIRST), new AiProviderId(7));

        self::assertSame(
            [['customPath' => 'configuration/aiProviders', 'uuid' => '11111111-1111-4111-8111-111111111111']],
            $this->vault->deleteCalls,
        );
        self::assertSame([], $this->vault->writeManyCalls);
        self::assertSame([], $this->logger->records());
    }

    public function testAFailureIsLoggedAsAnErrorWithoutTheToken(): void
    {
        $this->vault->deleteThrows = true;

        $this->purger->purge(new StoredApiToken(self::FIRST), new AiProviderId(7));

        self::assertCount(1, $this->vault->deleteCalls);
        self::assertCount(1, $this->logger->records());
        $record = $this->logger->records()[0];
        // an error: the log of the web requests drops warnings
        self::assertSame('error', $record['level']);
        self::assertSame('11111111-1111-4111-8111-111111111111', $record['context']['vault_entry']);
        self::assertSame('configuration/aiProviders', $record['context']['vault_path']);
        self::assertSame(7, $record['context']['ai_provider_id']);
        self::assertArrayHasKey('exception', $record['context']);
        self::assertStringNotContainsString('_AI_API_TOKEN', json_encode($record['context'], \JSON_THROW_ON_ERROR));
    }

    public function testAReferenceNamingNoEntryIsLoggedAsAnErrorAndNothingIsDeleted(): void
    {
        $this->vault->extractedUuids[self::FIRST] = null;

        $this->purger->purge(new StoredApiToken(self::FIRST), new AiProviderId(7));

        self::assertSame([], $this->vault->deleteCalls);
        self::assertCount(1, $this->logger->records());
        self::assertSame('error', $this->logger->records()[0]['level']);
        self::assertSame(7, $this->logger->records()[0]['context']['ai_provider_id']);
        self::assertSame('no uuid in the reference', $this->logger->records()[0]['context']['reason']);
        self::assertSame('configuration/aiProviders', $this->logger->records()[0]['context']['vault_path']);
        self::assertStringNotContainsString(self::FIRST, json_encode($this->logger->records(), \JSON_THROW_ON_ERROR));
    }

    public function testAnEntryNamedByAPathTraversalIsNotDeleted(): void
    {
        $traversal = 'secret::vault::configuration/aiProviders/../::_AI_API_TOKEN';
        $this->vault->extractedUuids[$traversal] = '..';

        $this->purger->purge(new StoredApiToken($traversal), new AiProviderId(7));

        self::assertSame([], $this->vault->deleteCalls);
        self::assertCount(1, $this->logger->records());
        self::assertSame('malformed uuid', $this->logger->records()[0]['context']['reason']);
        self::assertStringNotContainsString('..', json_encode(array_column($this->logger->records(), 'message'), \JSON_THROW_ON_ERROR));
    }
}
