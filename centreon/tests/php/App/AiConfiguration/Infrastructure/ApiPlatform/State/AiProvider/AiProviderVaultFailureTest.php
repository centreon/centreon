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
use App\AiConfiguration\Infrastructure\Dbal\DbalAiProviderRepository;
use App\Shared\Domain\VaultInterface;
use Doctrine\DBAL\Connection;
use Tests\App\Shared\Double\FakeVault;

/**
 * The vault can not read back or write a provider token: an upstream
 * dependency failed, which the API reports as a 502. A failed purge of a token the change stopped
 * referencing does not fail the request: the entry is purged, best effort, once the change is committed.
 */
final class AiProviderVaultFailureTest extends AiProviderApiTestCase
{
    private const STORED_UUID = '11111111-1111-4111-8111-111111111111';
    private const STORED_TOKEN = 'secret::vault::configuration/aiProviders/' . self::STORED_UUID . '::_AI_API_TOKEN';
    private const SUBMITTED_TOKEN = 'a-submitted-token-that-never-leaks';

    public function testAnUnreadableStoredTokenReturns502(): void
    {
        $id = $this->addProviderWithAVaultStoredToken();
        $this->useFailingVault();
        $this->login();

        $this->request('POST', self::ENDPOINT . '/' . $id . '/test', ['json' => []]);

        self::assertResponseStatusCodeSame(502);
    }

    public function testAFailedVaultWriteOnCreationReturns502AndSavesNothing(): void
    {
        $vault = $this->useVault();
        $vault->writeThrows = true;
        $this->login();

        $response = $this->request('POST', self::ENDPOINT, [
            'json' => [
                'name' => 'Vault-backed provider',
                'type' => 'anthropic',
                'api_token' => self::SUBMITTED_TOKEN,
                'default_model' => 'claude-sonnet-4-6',
            ],
        ]);

        self::assertResponseStatusCodeSame(502);
        self::assertStringNotContainsString(self::SUBMITTED_TOKEN, $response->getContent(false));
        self::assertCount(1, $vault->writeManyCalls);
        self::assertSame([], $this->findRowsNamed('Vault-backed provider'));
    }

    public function testAFailedVaultWriteOnUpdateReturns502AndChangesNothing(): void
    {
        $id = $this->addProviderWithAVaultStoredToken();
        $rowsBefore = $this->findRowsNamed('Anthropic production');
        $vault = $this->useVault();
        $vault->writeThrows = true;
        $this->login();

        $response = $this->request('PATCH', self::ENDPOINT . '/' . $id, [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['default_model' => 'claude-opus-4-8', 'api_token' => self::SUBMITTED_TOKEN],
        ]);

        self::assertResponseStatusCodeSame(502);
        self::assertStringNotContainsString(self::SUBMITTED_TOKEN, $response->getContent(false));
        self::assertCount(1, $vault->writeManyCalls);
        self::assertCount(1, $rowsBefore);
        self::assertSame($rowsBefore, $this->findRowsNamed('Anthropic production'));
    }

    public function testAFailedVaultPurgeOnDeletionStillDeletesTheProvider(): void
    {
        $id = $this->addProviderWithAVaultStoredToken();
        $vault = $this->useVault();
        $vault->deleteThrows = true;
        $this->login();

        $this->request('DELETE', self::ENDPOINT . '/' . $id);

        self::assertResponseStatusCodeSame(204);
        self::assertCount(1, $vault->deleteCalls);
        self::assertSame([], $this->findRowsNamed('Anthropic production'));
    }

    public function testAFailedVaultPurgeOnTokenRemovalStillSavesTheUpdate(): void
    {
        $id = $this->addProviderWithAVaultStoredToken(AiProviderTypeEnum::OpenAiCompatible);
        $vault = $this->useVault();
        $vault->deleteThrows = true;
        $this->login();

        $this->request('PATCH', self::ENDPOINT . '/' . $id, [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['remove_api_token' => true],
        ]);

        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $vault->deleteCalls);
        self::assertStringNotContainsString('secret::', json_encode($this->findRowsNamed('Anthropic production'), \JSON_THROW_ON_ERROR));
    }

    public function testReplacingTheTokenPurgesTheOldEntryAfterTheSave(): void
    {
        $id = $this->addProviderWithAVaultStoredToken();
        $vault = $this->useVault();
        $nestingLevels = $this->recordNestingLevelsOnDelete($vault);
        $baseLevel = $this->connection()->getTransactionNestingLevel();
        $this->login();

        $this->request('PATCH', self::ENDPOINT . '/' . $id, [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['api_token' => self::SUBMITTED_TOKEN],
        ]);

        self::assertResponseStatusCodeSame(200);
        self::assertSame([['customPath' => 'configuration/aiProviders', 'uuid' => self::STORED_UUID]], $vault->deleteCalls);
        self::assertSame(
            'secret::vault::configuration/aiProviders/new-uuid::_AI_API_TOKEN',
            $this->storedTokenOf('Anthropic production'),
        );
        // purged outside of the transaction of the update
        self::assertSame([$baseLevel], $nestingLevels->getArrayCopy());
    }

    public function testRemovingTheTokenPurgesItsEntry(): void
    {
        $id = $this->addProviderWithAVaultStoredToken(AiProviderTypeEnum::OpenAiCompatible);
        $vault = $this->useVault();
        $this->login();

        $this->request('PATCH', self::ENDPOINT . '/' . $id, [
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['remove_api_token' => true],
        ]);

        self::assertResponseStatusCodeSame(200);
        self::assertSame([['customPath' => 'configuration/aiProviders', 'uuid' => self::STORED_UUID]], $vault->deleteCalls);
        self::assertNull($this->storedTokenOf('Anthropic production'));
    }

    public function testDeletingTheProviderPurgesItsEntry(): void
    {
        $id = $this->addProviderWithAVaultStoredToken();
        $vault = $this->useVault();
        $nestingLevels = $this->recordNestingLevelsOnDelete($vault);
        $baseLevel = $this->connection()->getTransactionNestingLevel();
        $this->login();

        $this->request('DELETE', self::ENDPOINT . '/' . $id);

        self::assertResponseStatusCodeSame(204);
        self::assertSame([['customPath' => 'configuration/aiProviders', 'uuid' => self::STORED_UUID]], $vault->deleteCalls);
        self::assertSame([], $this->findRowsNamed('Anthropic production'));
        // purged outside of the transaction of the deletion
        self::assertSame([$baseLevel], $nestingLevels->getArrayCopy());
    }

    private function storedTokenOf(string $name): ?string
    {
        $rows = $this->findRowsNamed($name);
        self::assertCount(1, $rows);
        $configuration = $rows[0]['configuration'];
        self::assertIsString($configuration);
        $decoded = json_decode($configuration, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        $token = $decoded['api_token'] ?? null;
        self::assertTrue($token === null || \is_string($token));

        return $token;
    }

    /**
     * Added through the repository: a vault reference can not be submitted through the API.
     */
    private function addProviderWithAVaultStoredToken(AiProviderTypeEnum $type = AiProviderTypeEnum::Anthropic): int
    {
        /** @var DbalAiProviderRepository $repository */
        $repository = self::getContainer()->get(DbalAiProviderRepository::class);
        $aiProvider = new AiProvider(
            id: null,
            name: new AiProviderName('Anthropic production'),
            type: $type,
            endpointUrl: new EndpointUrl('https://api.anthropic.com'),
            apiToken: new StoredApiToken(self::STORED_TOKEN),
            defaultModel: new ModelName('claude-sonnet-4-6'),
            fastModel: null,
            description: null,
            isActivated: true,
        );
        $repository->add($aiProvider);

        return $aiProvider->id()->value;
    }

    /**
     * Swapped in before the one request of the test: the kernel is rebooted between two requests.
     */
    private function useFailingVault(): void
    {
        $this->useVault()->resolveThrows = true;
    }

    /**
     * Swapped in before the one request of the test: the kernel is rebooted between two requests.
     */
    private function useVault(): FakeVault
    {
        $vault = new FakeVault();
        self::getContainer()->set(VaultInterface::class, $vault);

        return $vault;
    }

    /**
     * @return \ArrayObject<int, int> the transaction nesting level at each deletion in the vault
     */
    private function recordNestingLevelsOnDelete(FakeVault $vault): \ArrayObject
    {
        $connection = $this->connection();
        /** @var \ArrayObject<int, int> $nestingLevels */
        $nestingLevels = new \ArrayObject();
        $vault->onDelete = static function () use ($nestingLevels, $connection): void {
            $nestingLevels[] = $connection->getTransactionNestingLevel();
        };

        return $nestingLevels;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function findRowsNamed(string $name): array
    {
        $connection = $this->connection();

        return $connection->fetchAllAssociative(
            'SELECT * FROM ' . DbalAiProviderRepository::TABLE_NAME . ' WHERE name = :name',
            ['name' => $name],
        );
    }
}
