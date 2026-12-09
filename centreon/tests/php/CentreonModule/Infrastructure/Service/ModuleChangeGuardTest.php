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

namespace Tests\CentreonModule\Infrastructure\Service;

use CentreonLegacy\Core\Cache\CacheClearer;
use CentreonLegacy\Core\Cache\PendingCacheClearRepository;
use CentreonModule\Infrastructure\Service\ModuleChangeGuard;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Tests\CentreonLegacy\Core\Module\Double\InMemoryOptionsConnection;

final class ModuleChangeGuardTest extends TestCase
{
    private LockFactory $lockFactory;

    private int $pauses = 0;

    /** @var \Closure(int): void|null run at each pause while waiting for the update lock */
    private ?\Closure $whilePausing = null;

    private ModuleChangeGuard $guard;

    protected function setUp(): void
    {
        $this->lockFactory = new LockFactory(new InMemoryStore());
        $cacheClearer = new class () extends CacheClearer {
            protected function run(array $command): void
            {
            }
        };
        $this->guard = new ModuleChangeGuard(
            $this->lockFactory,
            new PendingCacheClearRepository(new InMemoryOptionsConnection()),
            $cacheClearer,
            function (): void {
                ++$this->pauses;
                if ($this->whilePausing !== null) {
                    ($this->whilePausing)($this->pauses);
                }
            },
        );
    }

    public function testRunsTheChangeUnderTheUpdateLockAndReleasesIt(): void
    {
        $isHeld = false;

        self::assertTrue($this->guard->withLock(function () use (&$isHeld): void {
            $isHeld = ! $this->lockFactory->createLock('update-centreon')->acquire();
        }));

        self::assertTrue($isHeld);
        self::assertTrue($this->lockFactory->createLock('update-centreon')->acquire());
    }

    public function testReleasesTheUpdateLockWhenTheChangeFails(): void
    {
        try {
            $this->guard->withLock(static fn () => throw new \RuntimeException('module upgrade failed'));
            self::fail('The failure must reach the caller');
        } catch (\RuntimeException $exception) {
            self::assertSame('module upgrade failed', $exception->getMessage());
        }

        self::assertTrue($this->lockFactory->createLock('update-centreon')->acquire());
    }

    public function testWaitsForAShortHolderOfTheUpdateLock(): void
    {
        $listing = $this->lockFactory->createLock('update-centreon');
        self::assertTrue($listing->acquire());
        $this->whilePausing = static function (int $pauses) use ($listing): void {
            if ($pauses === 3) {
                $listing->release();
            }
        };
        $isRun = false;

        self::assertTrue($this->guard->withLock(static function () use (&$isRun): void {
            $isRun = true;
        }));

        self::assertTrue($isRun);
        self::assertSame(3, $this->pauses);
    }

    public function testGivesUpWithoutRunningTheChangeWhileAnotherUpdateRuns(): void
    {
        $runningUpdate = $this->lockFactory->createLock('update-centreon');
        self::assertTrue($runningUpdate->acquire());
        $isRun = false;

        self::assertFalse($this->guard->withLock(static function () use (&$isRun): void {
            $isRun = true;
        }));

        self::assertFalse($isRun);
        self::assertSame(59, $this->pauses, 'Given up after a minute');
    }
}
