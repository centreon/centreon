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

namespace Tests\App\Upgrade\Infrastructure;

use App\Upgrade\Application\CacheClearerInterface;
use App\Upgrade\Domain\Repository\ModuleRepository;
use App\Upgrade\Infrastructure\Legacy\LegacyCacheClearer;
use App\Upgrade\Infrastructure\Legacy\LegacyModuleRepository;
use CentreonLegacy\ServiceProvider as LegacyServiceProvider;
use CentreonModule\ServiceProvider;
use Pimple\Container;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Lock\LockFactory;

/**
 * The platform update runs from the new kernel, which reaches the legacy module engine.
 */
final class UpgradeWiringTest extends KernelTestCase
{
    public function testTheModulesAreUpgradedWithTheExtensionManagerEngine(): void
    {
        self::assertInstanceOf(LegacyModuleRepository::class, self::getContainer()->get(ModuleRepository::class));
        self::assertInstanceOf(LegacyCacheClearer::class, self::getContainer()->get(CacheClearerInterface::class));

        // Its services need the legacy configuration, which bin/console.new loads: see MigrationLauncherIntegrationTest.
        $legacyContainer = self::getContainer()->get('upgrade.legacy_container');
        self::assertInstanceOf(Container::class, $legacyContainer);
        self::assertTrue($legacyContainer->offsetExists(ServiceProvider::CENTREON_MODULE));
    }

    public function testAModuleUpdateWaitsForThePlatformUpdate(): void
    {
        /** @var LockFactory $kernelLocks */
        $kernelLocks = self::getContainer()->get(LockFactory::class);
        $platformUpdate = $kernelLocks->createLock('update-centreon');
        self::assertTrue($platformUpdate->acquire());

        /** @var Container $legacyContainer */
        $legacyContainer = self::getContainer()->get('upgrade.legacy_container');
        /** @var LockFactory $legacyLocks */
        $legacyLocks = $legacyContainer[LegacyServiceProvider::CENTREON_LEGACY_LOCK_FACTORY];

        self::assertFalse($legacyLocks->createLock('update-centreon')->acquire());
    }
}
