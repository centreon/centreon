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

namespace Tests\Centreon\Infrastructure\MonitoringServer\Repository;

use Centreon\Domain\Contact\Interfaces\ContactInterface;
use Centreon\Domain\Exception\TimeoutException;
use Centreon\Domain\Repository\RepositoryException;
use Centreon\Infrastructure\MonitoringServer\Repository\MonitoringServerConfigurationRepositoryApi;
use Core\Security\Authentication\Domain\Model\AuthenticationTokens;
use Core\Security\Authentication\Domain\Model\NewProviderToken;
use PHPUnit\Framework\TestCase;
use Security\Domain\Authentication\Interfaces\AuthenticationTokenServiceInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class MonitoringServerConfigurationRepositoryApiTest extends TestCase
{
    private const SUCCESS = '<response><statuscode>0</statuscode></response>';

    /** @var list<string> step and server of each request, in the order they were started */
    private array $startedRequests = [];

    /** @var array<string, mixed> */
    private array $serverBackup = [];

    private int $generationsSyncingLdap = 0;

    protected function setUp(): void
    {
        $this->serverBackup = $_SERVER;
        $_SERVER['REQUEST_SCHEME'] = 'http';
        $_SERVER['SERVER_NAME'] = 'localhost';
        $_SERVER['REQUEST_URI'] = '/centreon/api/latest/configuration/monitoring-servers/generate-and-reload';
        $this->startedRequests = [];
        $this->generationsSyncingLdap = 0;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->serverBackup;
    }

    public function testServersAreExportedConcurrentlyUpToTheLimit(): void
    {
        $repository = $this->createRepository(fn (): MockResponse => new MockResponse(self::SUCCESS));
        $repository->setMaxConcurrentExports(2);

        $errors = $repository->generateAndMoveConfigurations([1, 2, 3]);

        $this->assertSame([], $errors);
        $this->assertSame(['sync', 'generate 1', 'generate 2'], array_slice($this->startedRequests, 0, 3));
        $this->assertNotSame('generate 3', $this->startedRequests[3], 'Server 3 must wait for a free slot.');
        $this->assertEqualsCanonicalizing(
            ['sync', 'generate 1', 'generate 2', 'generate 3', 'move 1', 'move 2', 'move 3'],
            $this->startedRequests,
        );
        foreach ([1, 2, 3] as $serverId) {
            $this->assertLessThan(
                array_search("move {$serverId}", $this->startedRequests, true),
                array_search("generate {$serverId}", $this->startedRequests, true),
            );
        }
    }

    public function testLdapContactGroupsAreSyncedOnceBeforeTheGenerations(): void
    {
        $repository = $this->createRepository(fn (): MockResponse => new MockResponse(self::SUCCESS));

        $repository->generateAndMoveConfigurations([1, 2, 3]);

        $this->assertSame('sync', $this->startedRequests[0]);
        $this->assertSame(1, array_count_values($this->startedRequests)['sync']);
        $this->assertSame(0, $this->generationsSyncingLdap, 'Each generation must skip the LDAP sync.');
    }

    public function testLdapSyncFailureStopsEveryServer(): void
    {
        $repository = $this->createRepository(
            fn (string $step): MockResponse => $step === 'sync'
                ? new MockResponse('<response><statuscode>1</statuscode><error>LDAP down</error></response>')
                : new MockResponse(self::SUCCESS)
        );

        $errors = $repository->generateAndMoveConfigurations([1, 2]);

        $this->assertSame([1, 2], array_keys($errors));
        $this->assertSame('LDAP down', $errors[1]->getMessage());
        $this->assertSame(['sync'], $this->startedRequests);
    }

    public function testFailingServerDoesNotStopTheOthers(): void
    {
        $repository = $this->createRepository(
            fn (string $step, int $serverId): MockResponse => $step === 'generate' && $serverId === 2
                ? new MockResponse('<response><statuscode>1</statuscode><error>Broken poller</error></response>')
                : new MockResponse(self::SUCCESS)
        );

        $errors = $repository->generateAndMoveConfigurations([1, 2, 3]);

        $this->assertSame([2], array_keys($errors));
        $this->assertInstanceOf(RepositoryException::class, $errors[2]);
        $this->assertSame('Broken poller', $errors[2]->getMessage());
        $this->assertNotContains('move 2', $this->startedRequests);
        $this->assertContains('move 1', $this->startedRequests);
        $this->assertContains('move 3', $this->startedRequests);
    }

    public function testHttpErrorIsReportedForItsServerOnly(): void
    {
        $repository = $this->createRepository(
            fn (string $step, int $serverId): MockResponse => $step === 'generate' && $serverId === 2
                ? new MockResponse('Internal error', ['http_code' => 500])
                : new MockResponse(self::SUCCESS)
        );

        $errors = $repository->generateAndMoveConfigurations([1, 2, 3]);

        $this->assertSame([2], array_keys($errors));
        $this->assertInstanceOf(RepositoryException::class, $errors[2]);
        $this->assertStringContainsString('500', $errors[2]->getMessage());
        $this->assertContains('move 1', $this->startedRequests);
        $this->assertContains('move 3', $this->startedRequests);
    }

    public function testTimeoutIsReportedAsTimeout(): void
    {
        $repository = $this->createRepository(
            fn (string $step, int $serverId): MockResponse => $serverId === 1
                ? new MockResponse('', ['error' => 'Idle timeout reached'])
                : new MockResponse(self::SUCCESS)
        );

        $errors = $repository->generateAndMoveConfigurations([1, 2]);

        $this->assertSame([1], array_keys($errors));
        $this->assertInstanceOf(TimeoutException::class, $errors[1]);
        $this->assertContains('move 2', $this->startedRequests);
    }

    /**
     * @param callable(string, int): MockResponse $responseFactory
     */
    private function createRepository(callable $responseFactory): MonitoringServerConfigurationRepositoryApi
    {
        $httpClient = new MockHttpClient(
            function (string $method, string $url, array $options) use ($responseFactory): MockResponse {
                if (str_ends_with($url, 'syncLdapContactGroups.php')) {
                    $this->startedRequests[] = 'sync';

                    return $responseFactory('sync', 0);
                }
                $step = str_ends_with($url, 'generateFiles.php') ? 'generate' : 'move';
                parse_str((string) $options['body'], $body);
                $serverId = (int) $body['poller'];
                $this->startedRequests[] = "{$step} {$serverId}";
                if ($step === 'generate') {
                    $this->generationsSyncingLdap += ($body['ldap_sync'] ?? 'true') === 'false' ? 0 : 1;
                }

                return $responseFactory($step, $serverId);
            }
        );

        $tokenService = $this->createMock(AuthenticationTokenServiceInterface::class);
        $tokenService->method('findByContact')->willReturn(
            new AuthenticationTokens(1, 1, 'session', new NewProviderToken('token', new \DateTimeImmutable()), null)
        );

        return new MonitoringServerConfigurationRepositoryApi(
            $tokenService,
            $this->createMock(ContactInterface::class),
            $httpClient,
        );
    }
}
