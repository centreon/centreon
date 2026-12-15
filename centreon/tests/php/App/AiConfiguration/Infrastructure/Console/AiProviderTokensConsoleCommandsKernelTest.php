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

namespace Tests\App\AiConfiguration\Infrastructure\Console;

use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProvider;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderName;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderTypeEnum;
use App\AiConfiguration\Domain\Aggregate\AiProvider\EndpointUrl;
use App\AiConfiguration\Domain\Aggregate\AiProvider\ModelName;
use App\AiConfiguration\Domain\Aggregate\AiProvider\StoredApiToken;
use App\AiConfiguration\Infrastructure\Dbal\DbalAiProviderRepository;
use App\Shared\Domain\VaultInterface;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\App\Shared\Double\FakeVault;

/**
 * The vault commands for the AI providers, run through the real command bus and database: a token
 * goes to the vault and comes back, and its vault entry is purged once the revert is committed.
 */
final class AiProviderTokensConsoleCommandsKernelTest extends KernelTestCase
{
    private const PLAIN_TOKEN = 'a-plain-token-that-never-leaks';
    private const REFERENCE = 'secret::vault::configuration/aiProviders/11111111-1111-4111-8111-111111111111::_AI_API_TOKEN';
    private const OTHER_REFERENCE = 'secret::vault::configuration/aiProviders/22222222-2222-4222-8222-222222222222::_AI_API_TOKEN';

    private FakeVault $vault;

    private DbalAiProviderRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->vault = new FakeVault();
        $this->vault->mintsUuids = true;
        self::getContainer()->set(VaultInterface::class, $this->vault);

        /** @var DbalAiProviderRepository $repository */
        $repository = self::getContainer()->get(DbalAiProviderRepository::class);
        $this->repository = $repository;
    }

    public function testAPlaintextTokenGoesToTheVaultAndComesBackWithItsEntryPurgedAfterTheCommit(): void
    {
        $id = $this->givenAiProvider(new StoredApiToken(self::PLAIN_TOKEN));

        $migrate = $this->executeCommand('vault:migrate-credentials:ai-providers');

        self::assertSame(Command::SUCCESS, $migrate['exitCode']);
        self::assertStringContainsString('OK  AI provider ' . $id, $migrate['display']);
        self::assertStringNotContainsString(self::PLAIN_TOKEN, $migrate['display']);
        $reference = $this->storedToken($id);
        self::assertStringStartsWith('secret::vault::configuration/aiProviders/', $reference);
        self::assertNotSame(self::PLAIN_TOKEN, $reference);
        self::assertSame([], $this->vault->deleteCalls);

        // the fake vault keeps nothing: it answers for the entry that was just written
        $this->vault->resolved[$reference] = self::PLAIN_TOKEN;
        $nestingLevels = [];
        $connection = $this->connection();
        $baseLevel = $connection->getTransactionNestingLevel();
        $this->vault->onDelete = static function () use (&$nestingLevels, $connection): void {
            $nestingLevels[] = $connection->getTransactionNestingLevel();
        };

        $revert = $this->executeCommand('vault:revert-credentials:ai-providers');

        self::assertSame(Command::SUCCESS, $revert['exitCode']);
        self::assertStringContainsString('OK  AI provider ' . $id, $revert['display']);
        self::assertStringNotContainsString(self::PLAIN_TOKEN, $revert['display']);
        self::assertSame(self::PLAIN_TOKEN, $this->storedToken($id));
        self::assertCount(1, $this->vault->deleteCalls);
        self::assertSame('configuration/aiProviders', $this->vault->deleteCalls[0]['customPath']);
        $uuid = $this->vault->extractUuid($reference);
        self::assertNotNull($uuid);
        self::assertSame($uuid, $this->vault->deleteCalls[0]['uuid']);
        self::assertStringContainsString('If a vault entry could not be removed, it is logged as an error in ' . $this->logFile(), $revert['display']);
        // purged outside of the transaction of the revert
        self::assertSame([$baseLevel], $nestingLevels);
    }

    public function testAVaultThatFailsToDeleteTheEntryStillRevertsTheProvider(): void
    {
        $id = $this->givenAiProvider(new StoredApiToken(self::REFERENCE));
        $this->vault->resolved[self::REFERENCE] = self::PLAIN_TOKEN;
        $this->vault->deleteThrows = true;

        $revert = $this->executeCommand('vault:revert-credentials:ai-providers');

        self::assertSame(Command::SUCCESS, $revert['exitCode']);
        self::assertStringContainsString('OK  AI provider ' . $id, $revert['display']);
        self::assertSame(self::PLAIN_TOKEN, $this->storedToken($id));
        self::assertCount(1, $this->vault->deleteCalls);
    }

    public function testAFailedPurgeOfTheFirstEntryDoesNotStopTheRevertOfTheSecond(): void
    {
        $first = $this->givenAiProvider(new StoredApiToken(self::REFERENCE));
        $second = $this->givenAiProvider(new StoredApiToken(self::OTHER_REFERENCE), 'Mistral fallback');
        $this->vault->resolved[self::REFERENCE] = self::PLAIN_TOKEN;
        $this->vault->resolved[self::OTHER_REFERENCE] = self::PLAIN_TOKEN;
        $this->vault->deleteThrowsOnCall = 1;

        $revert = $this->executeCommand('vault:revert-credentials:ai-providers');

        self::assertSame(Command::SUCCESS, $revert['exitCode']);
        self::assertSame(self::PLAIN_TOKEN, $this->storedToken($first));
        self::assertSame(self::PLAIN_TOKEN, $this->storedToken($second));
        self::assertCount(2, $this->vault->deleteCalls);
    }

    #[DataProvider('valuesThatAreNoToken')]
    public function testAVaultValueThatIsNoTokenFailsTheProviderAndKeepsItsReference(string $value): void
    {
        $id = $this->givenAiProvider(new StoredApiToken(self::REFERENCE));
        $this->vault->resolved[self::REFERENCE] = $value;

        $revert = $this->executeCommand('vault:revert-credentials:ai-providers');

        self::assertSame(Command::FAILURE, $revert['exitCode']);
        self::assertStringContainsString('ERROR  AI provider ' . $id, $revert['display']);
        self::assertStringContainsString('The vault entry of this AI provider holds no valid API token: set a new API token on that provider, or delete it, then run the command again.', $revert['display']);
        // the value found in the vault is never echoed
        self::assertStringNotContainsString('other::_AI_API_TOKEN', $revert['display']);
        self::assertSame(self::REFERENCE, $this->storedToken($id));
        self::assertSame([], $this->vault->deleteCalls);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function valuesThatAreNoToken(): iterable
    {
        yield 'empty' => [''];

        yield 'a reference' => ['secret::vault::configuration/aiProviders/other::_AI_API_TOKEN'];
    }

    public function testAnEntryThatHoldsNoTokenDoesNotStopTheRevertOfTheNextOne(): void
    {
        $first = $this->givenAiProvider(new StoredApiToken(self::REFERENCE));
        $second = $this->givenAiProvider(new StoredApiToken(self::OTHER_REFERENCE), 'Mistral fallback');
        $this->vault->resolved[self::REFERENCE] = '';
        $this->vault->resolved[self::OTHER_REFERENCE] = self::PLAIN_TOKEN;

        $revert = $this->executeCommand('vault:revert-credentials:ai-providers');

        self::assertSame(Command::FAILURE, $revert['exitCode']);
        self::assertSame(self::REFERENCE, $this->storedToken($first));
        self::assertSame(self::PLAIN_TOKEN, $this->storedToken($second));
        self::assertCount(1, $this->vault->deleteCalls);
        self::assertSame($this->vault->extractUuid(self::OTHER_REFERENCE), $this->vault->deleteCalls[0]['uuid']);
    }

    public function testAnUnreadableEntryFailsTheProviderAndKeepsItsReference(): void
    {
        $id = $this->givenAiProvider(new StoredApiToken(self::REFERENCE));
        $this->vault->resolveThrows = true;

        $revert = $this->executeCommand('vault:revert-credentials:ai-providers');

        self::assertSame(Command::FAILURE, $revert['exitCode']);
        self::assertStringContainsString('can not be read from the vault', $revert['display']);
        self::assertSame(self::REFERENCE, $this->storedToken($id));
        self::assertSame([], $this->vault->deleteCalls);
    }

    public function testAnUnreachableVaultFailsTheMigrationWithAClearMessageAndKeepsThePlaintext(): void
    {
        $id = $this->givenAiProvider(new StoredApiToken(self::PLAIN_TOKEN));
        $this->vault->writeThrows = true;

        $migrate = $this->executeCommand('vault:migrate-credentials:ai-providers');

        self::assertSame(Command::FAILURE, $migrate['exitCode']);
        self::assertStringContainsString('could not be written to the vault', $migrate['display']);
        self::assertStringNotContainsString(self::PLAIN_TOKEN, $migrate['display']);
        self::assertSame(self::PLAIN_TOKEN, $this->storedToken($id));
    }

    public function testAFailedVaultWriteForTheFirstProviderDoesNotStopTheMigrationOfTheSecond(): void
    {
        $first = $this->givenAiProvider(new StoredApiToken(self::PLAIN_TOKEN));
        $second = $this->givenAiProvider(new StoredApiToken(self::PLAIN_TOKEN . '-2'), 'Mistral fallback');
        $this->vault->writeThrowsOnCall = 1;

        $migrate = $this->executeCommand('vault:migrate-credentials:ai-providers');

        self::assertSame(Command::FAILURE, $migrate['exitCode']);
        self::assertSame(self::PLAIN_TOKEN, $this->storedToken($first));
        self::assertStringStartsWith('secret::vault::configuration/aiProviders/', $this->storedToken($second));
    }

    /**
     * @return array{exitCode: int, display: string}
     */
    private function executeCommand(string $commandName): array
    {
        $tester = new CommandTester((new Application(self::$kernel ?? self::bootKernel()))->find($commandName));

        return ['exitCode' => $tester->execute([]), 'display' => $tester->getDisplay()];
    }

    private function givenAiProvider(StoredApiToken $apiToken, string $name = 'Anthropic production'): int
    {
        $aiProvider = new AiProvider(
            id: null,
            name: new AiProviderName($name),
            type: AiProviderTypeEnum::Anthropic,
            endpointUrl: new EndpointUrl('https://api.anthropic.com'),
            apiToken: $apiToken,
            defaultModel: new ModelName('claude-sonnet-4-6'),
            fastModel: null,
            description: null,
            isActivated: false,
        );
        $this->repository->add($aiProvider);

        return $aiProvider->id()->value;
    }

    private function storedToken(int $id): string
    {
        $row = $this->connection()->fetchOne(
            'SELECT configuration FROM ' . DbalAiProviderRepository::TABLE_NAME . ' WHERE id = :id',
            ['id' => $id],
        );
        self::assertIsString($row);
        $decoded = json_decode($row, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        self::assertIsString($decoded['api_token'] ?? null);

        return $decoded['api_token'];
    }

    private function logFile(): string
    {
        $container = self::getContainer();

        $logsDir = $container->getParameter('kernel.logs_dir');
        $environment = $container->getParameter('kernel.environment');
        self::assertIsString($logsDir);
        self::assertIsString($environment);

        return sprintf('%s/%s.web.log', $logsDir, $environment);
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
