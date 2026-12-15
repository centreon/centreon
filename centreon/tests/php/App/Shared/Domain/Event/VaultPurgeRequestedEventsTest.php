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

namespace Tests\App\Shared\Domain\Event;

use App\AiConfiguration\Domain\Event\AiProviderVaultPurgeRequested;
use App\MonitoringConfiguration\Domain\Event\HostVaultPurgeRequested;
use App\Shared\Domain\Event\DeliveredAfterCommitInterface;
use PHPUnit\Framework\TestCase;

/**
 * A vault purge cannot be rolled back: an event asking for one that is delivered before the commit
 * would delete entries a rolled-back change still references.
 */
final class VaultPurgeRequestedEventsTest extends TestCase
{
    public function testEveryVaultPurgeRequestIsDeliveredAfterTheCommit(): void
    {
        $classes = $this->vaultPurgeRequestedClasses();

        // positive control: the scan must find the known ones
        self::assertContains(AiProviderVaultPurgeRequested::class, $classes);
        self::assertContains(HostVaultPurgeRequested::class, $classes);

        foreach ($classes as $class) {
            self::assertTrue(
                is_subclass_of($class, DeliveredAfterCommitInterface::class),
                sprintf('%s must implement DeliveredAfterCommitInterface.', $class),
            );
        }
    }

    /**
     * @return list<class-string>
     */
    private function vaultPurgeRequestedClasses(): array
    {
        $root = dirname(__DIR__, 6) . '/src/App';
        $classes = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo && str_ends_with($file->getFilename(), 'VaultPurgeRequested.php')) {
                $relative = mb_substr($file->getPathname(), mb_strlen($root) + 1, -4);
                /** @var class-string $class */
                $class = 'App\\' . str_replace('/', '\\', $relative);
                $classes[] = $class;
            }
        }

        return $classes;
    }
}
