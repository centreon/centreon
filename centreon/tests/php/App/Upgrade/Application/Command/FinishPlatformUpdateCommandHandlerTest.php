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

use App\Upgrade\Application\Command\FinishPlatformUpdateCommand;
use App\Upgrade\Application\Command\FinishPlatformUpdateCommandHandler;
use App\Upgrade\Application\Service\PlatformUpdateSteps;
use App\Upgrade\Domain\Exception\MigrationSetBusyException;
use PHPUnit\Framework\TestCase;
use Tests\App\Upgrade\Infrastructure\Double\FakeUpdateLocker;
use Tests\App\Upgrade\Infrastructure\Double\FakeUpdateRepository;
use Tests\App\Upgrade\Infrastructure\Double\FakeUpgradeLogger;

final class FinishPlatformUpdateCommandHandlerTest extends TestCase
{
    private FakeUpdateRepository $updateRepository;

    private FakeUpdateLocker $locker;

    private FakeUpgradeLogger $logger;

    private FinishPlatformUpdateCommandHandler $handler;

    protected function setUp(): void
    {
        $this->updateRepository = new FakeUpdateRepository();
        $this->locker = new FakeUpdateLocker();
        $this->logger = new FakeUpgradeLogger();
        $this->handler = new FinishPlatformUpdateCommandHandler(
            $this->updateRepository,
            $this->locker,
            new PlatformUpdateSteps($this->updateRepository, $this->logger),
        );
    }

    public function testBacksUpThenRemovesTheInstallDirectory(): void
    {
        ($this->handler)(new FinishPlatformUpdateCommand());

        self::assertSame(['backup', 'remove'], $this->updateRepository->calls);
        self::assertSame(
            ['24.10.0'],
            array_values(array_unique(array_map(static fn (array $call): ?string => $call['version'] ?? null, $this->logger->calls))),
        );
        self::assertTrue($this->locker->unlockCalled);
    }

    public function testDoesNothingWithoutInstallDirectory(): void
    {
        $this->updateRepository->installDirectoryPresent = false;

        ($this->handler)(new FinishPlatformUpdateCommand());

        self::assertSame([], $this->updateRepository->calls);
    }

    public function testRefusesToRunWhileAnotherUpdateHoldsTheLock(): void
    {
        $this->locker->lockAvailable = false;

        $this->expectException(MigrationSetBusyException::class);

        try {
            ($this->handler)(new FinishPlatformUpdateCommand());
        } finally {
            self::assertSame([], $this->updateRepository->calls);
        }
    }

    public function testFailsAndReleasesTheLockWhenTheCurrentVersionIsUnknown(): void
    {
        $this->updateRepository->currentVersion = null;

        try {
            ($this->handler)(new FinishPlatformUpdateCommand());
            self::fail('An unknown version must stop the finish');
        } catch (\RuntimeException $exception) {
            self::assertSame('Cannot retrieve the current platform version', $exception->getMessage());
        }

        self::assertSame([], $this->updateRepository->calls);
        self::assertTrue($this->locker->unlockCalled);
    }
}
