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

namespace App\Upgrade\Infrastructure\Lock;

use App\Upgrade\Application\UpdateLockerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\LockInterface;

final class SymfonyUpdateLocker implements UpdateLockerInterface
{
    public const string LOCK_NAME = 'update-centreon';

    private LockInterface $lock;

    public function __construct(
        LockFactory $lockFactory,
        #[Autowire(param: 'upgrade.lib_dir')]
        private readonly ?string $libDirectory = null,
    ) {
        $this->lock = $lockFactory->createLock(self::LOCK_NAME);
    }

    public function lock(): bool
    {
        return $this->acquire(null);
    }

    public function lockForWeb(string $run): bool
    {
        return $this->acquire($run);
    }

    public function releaseWebReservation(string $run): void
    {
        $path = $this->libDirectory . '/installs/.web-updating';
        if (is_file($path) && file_get_contents($path) === $run && ! unlink($path)) {
            throw new \RuntimeException('Cannot release the web update reservation.');
        }
    }

    private function acquire(?string $run): bool
    {
        if (! $this->lock->acquire()) {
            return false;
        }
        try {
            if ($this->libDirectory === null) {
                return true;
            }
            $directory = $this->libDirectory . '/installs';
            $reservation = $directory . '/.web-updating';
            if (is_file($directory . '/.web-installing')
                || (is_file($reservation) && ($run === null || file_get_contents($reservation) !== $run))) {
                $this->unlock();

                return false;
            }
            if ($run !== null && ! is_file($reservation)) {
                (new Filesystem())->dumpFile($reservation, $run);
            }

            return true;
        } catch (\Throwable $exception) {
            $this->unlock();
            throw $exception;
        }
    }

    public function unlock(): void
    {
        $this->lock->release();
    }
}
