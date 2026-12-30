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

namespace CentreonModule\Infrastructure\Service;

use Adaptation\Log\LoggerUpgrade;
use CentreonLegacy\Core\Cache\CacheClearer;
use CentreonLegacy\Core\Cache\PendingCacheClearRepository;
use Composer\InstalledVersions;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\LockInterface;

/**
 * The update lock and the deferred cache clear of module changes, for the Extension Manager and the upgrade wizard.
 */
final readonly class ModuleChangeGuard
{
    /** Shared with the platform update. */
    private const string LOCK_NAME = 'update-centreon';
    private const int UPDATE_LOCK_ATTEMPTS = 60;

    /**
     * @param \Closure(): void $pause between two attempts to take the update lock
     */
    public function __construct(
        private LockFactory $lockFactory,
        private PendingCacheClearRepository $pendingCacheClear,
        private CacheClearer $cacheClearer,
        private \Closure $pause,
    ) {
    }

    /**
     * Waits up to a minute: enough for a listing's cache clear, not for a platform update.
     *
     * @return LockInterface|null null while another update holds it
     */
    public function lock(): ?LockInterface
    {
        $lock = $this->lockFactory->createLock(self::LOCK_NAME);
        for ($attempt = 1; ! $lock->acquire(); ++$attempt) {
            if ($attempt === self::UPDATE_LOCK_ATTEMPTS) {
                return null;
            }
            ($this->pause)();
        }

        return $lock;
    }

    /**
     * @param callable(): void $change
     *
     * @return bool false, without running the change, while another update holds the lock
     */
    public function withLock(callable $change): bool
    {
        $lock = $this->lock();
        if ($lock === null) {
            return false;
        }

        try {
            $change();
        } finally {
            $this->release($lock);
        }

        return true;
    }

    /**
     * Clears what an interrupted batch left pending, unless an update runs: its batch clears last.
     */
    public function clearPendingCache(): void
    {
        if (! $this->pendingCacheClear->isPending()) {
            return;
        }

        $lock = $this->lockFactory->createLock(self::LOCK_NAME);
        if (! $lock->acquire()) {
            return;
        }

        try {
            $this->clearCache();
        } finally {
            $this->release($lock);
        }
    }

    /**
     * Recorded before the update: the batch may never send its final clear.
     *
     * @return bool false when it cannot be recorded, so the update clears the cache itself
     */
    public function deferCacheClear(string $module): bool
    {
        try {
            $this->pendingCacheClear->markPending();

            return true;
        } catch (\Throwable $exception) {
            LoggerUpgrade::create()->error(
                InstalledVersions::getRootPackage()['pretty_version'],
                sprintf('Deferring the cache clear of the "%s" module update failed', $module),
                $exception
            );

            return false;
        }
    }

    /**
     * Call it under the update lock.
     */
    public function clearCache(): void
    {
        try {
            $this->cacheClearer->clear();
        } catch (\Throwable $exception) {
            try {
                $this->pendingCacheClear->markPending();
            } catch (\Throwable $markFailure) {
                LoggerUpgrade::create()->error(InstalledVersions::getRootPackage()['pretty_version'], $markFailure->getMessage(), $markFailure);
            }

            throw $exception;
        }

        // After the clear: a killed worker leaves it pending for the next listing.
        try {
            $this->pendingCacheClear->forget();
        } catch (\Throwable $exception) {
            LoggerUpgrade::create()->warning(InstalledVersions::getRootPackage()['pretty_version'], $exception->getMessage(), $exception);
        }
    }

    private function release(LockInterface $lock): void
    {
        try {
            $lock->release();
        } catch (\Throwable $exception) {
            LoggerUpgrade::create()->error(InstalledVersions::getRootPackage()['pretty_version'], 'Releasing the update lock failed', $exception);
        }
    }
}
