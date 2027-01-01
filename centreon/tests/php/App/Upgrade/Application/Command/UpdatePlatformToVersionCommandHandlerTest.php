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

namespace Tests\App\Upgrade\Application\Command;

use App\Upgrade\Application\Command\UpdatePlatformToVersionCommand;
use App\Upgrade\Application\Command\UpdatePlatformToVersionCommandHandler;
use App\Upgrade\Application\Service\PlatformUpdateSteps;
use App\Upgrade\Domain\Exception\MigrationSetBusyException;
use PHPUnit\Framework\TestCase;
use Tests\App\Upgrade\Infrastructure\Double\FakeUpdateLocker;
use Tests\App\Upgrade\Infrastructure\Double\FakeUpdateRepository;
use Tests\App\Upgrade\Infrastructure\Double\FakeUpdateScriptFinder;
use Tests\App\Upgrade\Infrastructure\Double\FakeUpgradeLogger;

final class UpdatePlatformToVersionCommandHandlerTest extends TestCase
{
    private FakeUpdateRepository $updateRepository;

    private FakeUpdateScriptFinder $scriptFinder;

    private FakeUpdateLocker $locker;

    private FakeUpgradeLogger $logger;

    private UpdatePlatformToVersionCommandHandler $handler;

    protected function setUp(): void
    {
        $this->updateRepository = new FakeUpdateRepository();
        $this->scriptFinder = new FakeUpdateScriptFinder();
        $this->scriptFinder->availableUpdates = ['24.10.1', '24.10.2'];

        $this->locker = new FakeUpdateLocker();
        $this->logger = new FakeUpgradeLogger();
        $this->handler = new UpdatePlatformToVersionCommandHandler(
            $this->updateRepository,
            $this->scriptFinder,
            $this->locker,
            $this->logger,
            new PlatformUpdateSteps($this->updateRepository, $this->logger),
        );
    }

    public function testUpdatesToTheNextVersionThenReturnsTheFollowingOne(): void
    {
        $next = ($this->handler)(new UpdatePlatformToVersionCommand('24.10.1'));

        self::assertSame('24.10.2', $next);
        self::assertSame(['24.10.1'], $this->updateRepository->updatesRun);
        self::assertSame(
            [
                ['start', null],
                ['step', 'monitoring_sql'], ['stepCompleted', 'monitoring_sql'],
                ['step', 'php_script'], ['stepCompleted', 'php_script'],
                ['step', 'configuration_sql'], ['stepCompleted', 'configuration_sql'],
                ['step', 'php_post_script'], ['stepCompleted', 'php_post_script'],
                ['step', 'update_version_information'], ['stepCompleted', 'update_version_information'],
                ['success', null],
            ],
            $this->loggedSteps(),
        );
        self::assertSame(['24.10.0', '24.10.1'], [$this->logger->calls[0]['fromVersion'] ?? null, $this->logger->calls[0]['toVersion'] ?? null]);
        self::assertTrue($this->locker->unlockCalled);
    }

    public function testReturnsNoVersionAfterTheLastOne(): void
    {
        $this->scriptFinder->availableUpdates = ['24.10.1'];

        self::assertNull(($this->handler)(new UpdatePlatformToVersionCommand('24.10.1')));
    }

    public function testAVersionAlreadyReachedRunsNothingAndReturnsTheNextUpdate(): void
    {
        $this->updateRepository->currentVersion = '24.10.1';
        $this->scriptFinder->availableUpdates = ['24.10.2'];

        self::assertSame('24.10.2', ($this->handler)(new UpdatePlatformToVersionCommand('24.10.1')));
        self::assertSame([], $this->updateRepository->updatesRun);
        self::assertSame([['info', null]], $this->loggedSteps());
        self::assertTrue($this->locker->unlockCalled);
    }

    public function testTheBusyLockIsLogged(): void
    {
        $this->locker->lockAvailable = false;

        try {
            ($this->handler)(new UpdatePlatformToVersionCommand('24.10.1'));
        } catch (MigrationSetBusyException) {
        }

        self::assertSame([['error', null]], $this->loggedSteps());
    }

    public function testRefusesAVersionThatIsNotTheNextUpdate(): void
    {
        try {
            ($this->handler)(new UpdatePlatformToVersionCommand('24.10.2'));
            self::fail('A version skipping another one must be refused');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame('24.10.2 is not the next update of 24.10.0: 24.10.1 is', $exception->getMessage());
        }

        self::assertSame([], $this->updateRepository->updatesRun);
        self::assertSame([['error', null]], $this->loggedSteps());
        self::assertTrue($this->locker->unlockCalled);
    }

    public function testRefusesAVersionWhenNoUpdateIsAvailable(): void
    {
        $this->scriptFinder->availableUpdates = [];

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('24.10.1 is not the next update of 24.10.0: none is available');

        ($this->handler)(new UpdatePlatformToVersionCommand('24.10.1'));
    }

    public function testRefusesToRunWhileAnotherUpdateHoldsTheLock(): void
    {
        $this->locker->lockAvailable = false;

        try {
            ($this->handler)(new UpdatePlatformToVersionCommand('24.10.1'));
            self::fail('The update must wait for the lock');
        } catch (MigrationSetBusyException) {
        }

        self::assertSame([], $this->updateRepository->updatesRun);
        self::assertFalse($this->locker->unlockCalled);
    }

    public function testAFailingStepIsLoggedAsAFailureOfTheVersionAndReleasesTheLock(): void
    {
        $this->updateRepository->monitoringSqlFailure = new \RuntimeException('Cannot execute query');

        try {
            ($this->handler)(new UpdatePlatformToVersionCommand('24.10.1'));
            self::fail('The failure must be rethrown');
        } catch (\RuntimeException $exception) {
            self::assertSame('Cannot execute query', $exception->getMessage());
        }

        self::assertSame([['start', null], ['step', 'monitoring_sql'], ['stepFailure', 'monitoring_sql'], ['failure', null]], $this->loggedSteps());
        self::assertSame(['24.10.0', '24.10.1'], [$this->logger->calls[3]['fromVersion'] ?? null, $this->logger->calls[3]['toVersion'] ?? null]);
        self::assertTrue($this->locker->unlockCalled);
    }

    /**
     * @return list<array{string, ?string}>
     */
    private function loggedSteps(): array
    {
        return array_map(
            static fn (array $call): array => [$call['method'], $call['stepName'] ?? null],
            $this->logger->calls,
        );
    }
}
