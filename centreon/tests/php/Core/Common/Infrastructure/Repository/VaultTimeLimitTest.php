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

namespace Tests\Core\Common\Infrastructure\Repository;

use Core\Common\Infrastructure\Repository\ReadVaultRepository;
use Core\Common\Infrastructure\Repository\WriteVaultRepository;
use Core\Security\Vault\Application\Repository\ReadVaultConfigurationRepositoryInterface;
use Core\Security\Vault\Domain\Model\VaultConfiguration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Security\Encryption;
use Symfony\Component\HttpClient\AmpHttpClient;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Utility\UUIDGenerator;

final class VaultTimeLimitTest extends TestCase
{
    /**
     * @param \Closure(ReadVaultConfigurationRepositoryInterface): mixed $request
     */
    #[DataProvider('provideRequests')]
    public function testAVaultThatAcceptsConnectionsAndNeverAnswersIsGivenUpOn(\Closure $request): void
    {
        $silent = $this->openSilentVault();

        $start = microtime(true);
        try {
            $request($this->configurationOf($silent));
            self::fail('The vault never answered');
        } catch (TransportExceptionInterface) {
            $waited = microtime(true) - $start;
            self::assertGreaterThan(0.4, $waited);
            // Well over the limit: the first request of a process is slow to start
            self::assertLessThan(20.0, $waited);
        } finally {
            fclose($silent);
        }
    }

    public function testManySecretsReadAtOnceAreWaitedForLonger(): void
    {
        $silent = $this->openSilentVault();
        $repository = new class ($this->configurationOf($silent), new AmpHttpClient()) extends ReadVaultRepository {
            protected const REQUEST_TIMEOUT = 0.2;
            protected const MULTIPLEXED_TIMEOUT = 2.0;

            public function getAuthenticationToken(): string
            {
                return 'token';
            }

            public function readMany(): void
            {
                $this->sendMultiplexedRequest('GET', ['uuid' => $this->buildUrl('uuid')]);
            }
        };

        $start = microtime(true);
        try {
            $repository->readMany();
            $waited = microtime(true) - $start;
            self::assertGreaterThan(1.9, $waited);
            self::assertLessThan(20.0, $waited);
        } finally {
            fclose($silent);
        }
    }

    /**
     * The limit is shorter for the test.
     *
     * @return iterable<string, array{\Closure(ReadVaultConfigurationRepositoryInterface): mixed}>
     */
    public static function provideRequests(): iterable
    {
        yield 'login' => [
            static fn (ReadVaultConfigurationRepositoryInterface $configuration): array => (new class ($configuration, new AmpHttpClient()) extends ReadVaultRepository {
                protected const REQUEST_TIMEOUT = 0.5;
            })->findFromPath('secret::vault::root/data/path/uuid::key'),
        ];

        yield 'read' => [
            static fn (ReadVaultConfigurationRepositoryInterface $configuration): array => (new class ($configuration, new AmpHttpClient()) extends ReadVaultRepository {
                protected const REQUEST_TIMEOUT = 0.5;

                public function getAuthenticationToken(): string
                {
                    return 'token';
                }
            })->findFromPath('secret::vault::root/data/path/uuid::key'),
        ];

        yield 'write' => [
            static fn (ReadVaultConfigurationRepositoryInterface $configuration): array => self::loggedInWriter($configuration)->upsert(inserts: ['key' => 'value']),
        ];

        yield 'delete' => [
            static fn (ReadVaultConfigurationRepositoryInterface $configuration) => self::loggedInWriter($configuration)->delete('uuid'),
        ];
    }

    private static function loggedInWriter(ReadVaultConfigurationRepositoryInterface $configuration): WriteVaultRepository
    {
        $repository = new class (new UUIDGenerator(), $configuration, new AmpHttpClient()) extends WriteVaultRepository {
            protected const REQUEST_TIMEOUT = 0.5;

            public function getAuthenticationToken(): string
            {
                return 'token';
            }
        };
        $repository->setCustomPath(WriteVaultRepository::HOST_VAULT_PATH);

        return $repository;
    }

    /**
     * @return resource
     */
    private function openSilentVault(): mixed
    {
        $silent = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($silent);

        return $silent;
    }

    /**
     * @param resource $server
     */
    private function configurationOf(mixed $server): ReadVaultConfigurationRepositoryInterface
    {
        $port = (int) mb_substr((string) mb_strrchr((string) stream_socket_get_name($server, false), ':'), 1);

        return new class ($port) implements ReadVaultConfigurationRepositoryInterface {
            public function __construct(private readonly int $port)
            {
            }

            public function exists(): bool
            {
                return true;
            }

            public function getLocation(): ?string
            {
                return null;
            }

            public function find(): VaultConfiguration
            {
                $encryption = (new Encryption())->setFirstKey('test-key');
                $encrypted = $encryption->setSecondKey('test-salt')->crypt('value');

                return new VaultConfiguration($encryption, 'vault', '127.0.0.1', $this->port, 'root', $encrypted, $encrypted, 'test-salt');
            }
        };
    }
}
