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

namespace Tests\App\AiConfiguration\Infrastructure\Dbal;

use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProvider;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderId;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderName;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderTypeEnum;
use App\AiConfiguration\Domain\Aggregate\AiProvider\ModelName;
use App\AiConfiguration\Domain\Aggregate\AiProvider\StoredApiToken;
use App\AiConfiguration\Domain\Exception\AiProviderWriteFailedException;
use App\AiConfiguration\Infrastructure\Dbal\DbalAiProviderRepository;
use App\AiConfiguration\Infrastructure\Dbal\DbalAiProviderTransformer;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\AbstractException;
use Doctrine\DBAL\Driver\PDO\SQLite\Driver as SqliteDriver;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DeadlockException;
use PHPUnit\Framework\TestCase;

/**
 * The write fails for a reason other than a unique key (here the table is missing from an in-memory
 * SQLite database): the driver message can quote the configuration, which holds the plain token.
 */
final class DbalAiProviderRepositoryWriteFailureTest extends TestCase
{
    private const TOKEN = 'sk-plain-provider-token-1234';

    private DbalAiProviderRepository $repository;

    protected function setUp(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->repository = new DbalAiProviderRepository($connection, new DbalAiProviderTransformer());
    }

    public function testAFailedInsertThrowsAGenericExceptionWithoutThePreviousOne(): void
    {
        try {
            $this->repository->add($this->newAiProvider(null));
            self::fail('The insert should have failed.');
        } catch (AiProviderWriteFailedException $exception) {
            self::assertNull($exception->getPrevious());
            self::assertSame('The AI provider configuration was not created: the database write failed.', $exception->getMessage());
            self::assertStringNotContainsString(self::TOKEN, (string) $exception);
        }
    }

    public function testAFailedUpdateNamesTheProviderWithoutThePreviousException(): void
    {
        try {
            $this->repository->update($this->newAiProvider(new AiProviderId(7)));
            self::fail('The update should have failed.');
        } catch (AiProviderWriteFailedException $exception) {
            self::assertNull($exception->getPrevious());
            self::assertSame('AI provider configuration 7 was not updated: the database write failed.', $exception->getMessage());
            self::assertStringNotContainsString(self::TOKEN, (string) $exception);
        }
    }

    public function testADeadlockOnInsertIsLetThroughUnchanged(): void
    {
        $deadlock = $this->deadlock();
        $repository = new DbalAiProviderRepository($this->failingConnection($deadlock), new DbalAiProviderTransformer());

        $this->expectExceptionObject($deadlock);

        $repository->add($this->newAiProvider(null));
    }

    public function testADeadlockOnUpdateIsLetThroughUnchanged(): void
    {
        $deadlock = $this->deadlock();
        $repository = new DbalAiProviderRepository($this->failingConnection($deadlock), new DbalAiProviderTransformer());

        $this->expectExceptionObject($deadlock);

        $repository->update($this->newAiProvider(new AiProviderId(7)));
    }

    private function deadlock(): DeadlockException
    {
        return new DeadlockException(
            new class ('Deadlock found when trying to get lock', '40001', 1213) extends AbstractException {
            },
            null,
        );
    }

    private function failingConnection(\Throwable $failure): Connection
    {
        $connection = new class (['memory' => true], new SqliteDriver()) extends Connection {
            public ?\Throwable $failure = null;

            public function executeStatement(string $sql, array $params = [], array $types = []): int|string
            {
                throw $this->failure ?? new \LogicException('No failure given.');
            }
        };
        $connection->failure = $failure;

        return $connection;
    }

    private function newAiProvider(?AiProviderId $id): AiProvider
    {
        $type = AiProviderTypeEnum::Anthropic;

        return new AiProvider(
            id: $id,
            name: new AiProviderName('Anthropic production'),
            type: $type,
            endpointUrl: $type->resolveEndpoint('https://api.anthropic.com'),
            apiToken: new StoredApiToken(self::TOKEN),
            defaultModel: new ModelName('claude-sonnet-4-6'),
            fastModel: null,
            description: null,
            isActivated: false,
        );
    }
}
