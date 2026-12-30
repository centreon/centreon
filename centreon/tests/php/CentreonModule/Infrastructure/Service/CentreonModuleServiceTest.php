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

use CentreonModule\Infrastructure\Entity\Module;
use CentreonModule\Infrastructure\Source\ModuleSource;
use CentreonModule\Infrastructure\Source\UnreadableWidgetConfigurationException;
use CentreonModule\Infrastructure\Source\WidgetSource;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

class CentreonModuleServiceTest extends TestCase
{
    public function testAModuleIsOutdatedWhenItsSourceSaysItIsNotUpToDate(): void
    {
        $this->assertTrue(CentreonModuleService::isOutdated($this->module('bam', updated: false)));
        $this->assertFalse(CentreonModuleService::isOutdated($this->module('bam', updated: true)));

        $notInstalled = $this->module('bam', updated: false);
        $notInstalled->setInstalled(false);
        $this->assertFalse(CentreonModuleService::isOutdated($notInstalled), 'A module that is not installed is never outdated');
    }

    public function testTheOutdatedModulesAreTheInstalledOnesTheSourceListsAsNotUpToDate(): void
    {
        $source = $this->createMock(ModuleSource::class);
        $source->expects($this->once())->method('getList')->with(null, true, false)->willReturn([$this->module('bam', updated: false)]);

        $this->assertSame(['bam'], array_map(static fn (Module $module): string => $module->getId(), $this->service($source)->getOutdated(ModuleSource::TYPE)));
        $this->assertSame([], $this->service($source)->getOutdated('unknown'));
    }

    public function testUpdatesAModuleOnlyWhileItIsOutdated(): void
    {
        $source = $this->createMock(ModuleSource::class);
        $source->method('getDetail')->willReturnMap([
            ['bam', $this->module('bam', updated: false)],
            ['license-manager', $this->module('license-manager', updated: true)],
            ['removed', null],
        ]);
        $source->expects($this->once())->method('update')->with('bam')->willReturn($this->module('bam', updated: true));
        $service = $this->service($source);

        $this->assertSame('bam', $service->updateIfOutdated('bam', ModuleSource::TYPE)?->getId());
        $this->assertNull($service->updateIfOutdated('license-manager', ModuleSource::TYPE));
        $this->assertNull($service->updateIfOutdated('removed', ModuleSource::TYPE));
    }

    public function testUpdateAllSkipsTheModulesAlreadyUpdatedAsADependency(): void
    {
        $source = $this->createMock(ModuleSource::class);
        $source->method('getList')->willReturn([$this->module('bam', updated: false), $this->module('license-manager', updated: false)]);
        // Updating bam brought its license-manager dependency up to date.
        $source->method('getDetail')->willReturnMap([
            ['bam', $this->module('bam', updated: false)],
            ['license-manager', $this->module('license-manager', updated: true)],
        ]);
        $source->expects($this->once())->method('update')->with('bam')->willReturn($this->module('bam', updated: true));

        $updated = $this->service($source)->updateAll(ModuleSource::TYPE);

        $this->assertSame(['bam'], array_map(static fn (Module $module): string => $module->getId(), $updated));
    }

    public function testUpdateAllSkipsADependencyUpdatedByAModuleThatThenFailed(): void
    {
        $source = $this->createMock(ModuleSource::class);
        $source->method('getList')->willReturn([$this->module('bam', updated: false), $this->module('license-manager', updated: false)]);
        $source->method('getDetail')->willReturnMap([
            ['license-manager', $this->module('license-manager', updated: true)],
        ]);
        $source->expects($this->once())->method('update')->with('bam')->willThrowException(new \Exception('upgrade.sql failed'));

        try {
            $this->service($source)->updateAll(ModuleSource::TYPE);
            $this->fail('The failure must be reported');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Some updates failed. bam: upgrade.sql failed', $exception->getMessage());
        }
    }

    public function testUpdateAllDropsTheFailureOfAModuleALaterOneUpdatedAsItsDependency(): void
    {
        $source = $this->createMock(ModuleSource::class);
        $source->method('getList')->willReturn([$this->module('license-manager', updated: false), $this->module('bam', updated: false)]);
        $licenseManagerUpdated = false;
        $source->method('getDetail')->willReturnCallback(function (string $id) use (&$licenseManagerUpdated): Module {
            return $this->module($id, updated: $id === 'license-manager' && $licenseManagerUpdated);
        });
        $source->method('update')->willReturnCallback(function (string $id) use (&$licenseManagerUpdated): Module {
            if ($id === 'license-manager') {
                throw new \Exception('locked table');
            }
            // Updating bam brought its license-manager dependency up to date.
            $licenseManagerUpdated = true;

            return $this->module($id, updated: true);
        });

        $updated = $this->service($source)->updateAll(ModuleSource::TYPE);

        $this->assertSame(['bam'], array_map(static fn (Module $module): string => $module->getId(), $updated));
    }

    public function testUpdateAllKeepsTheFailureOfAModuleRemovedMeanwhile(): void
    {
        $source = $this->createMock(ModuleSource::class);
        $source->method('getList')->willReturn([$this->module('bam', updated: false), $this->module('map', updated: false)]);
        $source->method('getDetail')->willReturnCallback(fn (string $id): ?Module => $id === 'bam' ? null : $this->module($id, updated: false));
        $source->method('update')->willReturnCallback(function (string $id): Module {
            if ($id === 'bam') {
                throw new \Exception('upgrade.sql failed');
            }

            return $this->module($id, updated: true);
        });

        try {
            $this->service($source)->updateAll(ModuleSource::TYPE);
            $this->fail('The failure must be reported');
        } catch (UpdatesFailedException $exception) {
            $this->assertSame(['bam' => 'upgrade.sql failed'], $exception->failures);
        }
    }

    public function testUpdateAllKeepsTheFailureOfAWidgetWhoseConfigurationCannotBeRead(): void
    {
        $unreadable = $this->module('grid-map', updated: true);
        $unreadable->setConfigurationError('permission denied');
        $source = $this->createMock(WidgetSource::class);
        $source->method('getList')->willReturn([$this->module('grid-map', updated: false), $this->module('clock', updated: false)]);
        $source->method('getDetail')->willReturnCallback(fn (string $id): Module => $id === 'grid-map' ? $unreadable : $this->module($id, updated: true));
        $source->method('update')->willReturnCallback(function (string $id): Module {
            if ($id === 'grid-map') {
                throw new \Exception('permission denied');
            }

            return $this->module($id, updated: true);
        });

        try {
            $this->service($source, WidgetSource::TYPE)->updateAll(WidgetSource::TYPE);
            $this->fail('The failure must be reported');
        } catch (UpdatesFailedException $exception) {
            $this->assertSame(['grid-map' => 'permission denied'], $exception->failures);
        }
    }

    public function testUpdateAllReadsAModuleAgainOnlyOnceAnotherWasAttempted(): void
    {
        $source = $this->createMock(ModuleSource::class);
        $source->method('getList')->willReturn([$this->module('bam', updated: false)]);
        // Nothing ran before it that could have upgraded it.
        $source->expects($this->never())->method('getDetail');
        $source->expects($this->once())->method('update')->with('bam')->willReturn($this->module('bam', updated: true));

        $this->service($source)->updateAll(ModuleSource::TYPE);
    }

    public function testUpdateAllAttemptsEveryModuleThenReportsTheFailures(): void
    {
        $source = $this->createMock(ModuleSource::class);
        $source->method('getList')->willReturn([$this->module('bam', updated: false), $this->module('map', updated: false)]);
        $source->method('getDetail')->willReturnCallback(fn (string $id): Module => $this->module($id, updated: false));
        $updatedModules = [];
        $source->expects($this->exactly(2))->method('update')->willReturnCallback(function (string $id) use (&$updatedModules): Module {
            if ($id === 'bam') {
                throw new \Exception('upgrade.sql failed');
            }
            $updatedModules[] = $id;

            return $this->module($id, updated: true);
        });

        try {
            $this->service($source)->updateAll(ModuleSource::TYPE);
            $this->fail('The failure must be reported');
        } catch (UpdatesFailedException $exception) {
            $this->assertSame('Some updates failed. bam: upgrade.sql failed', $exception->getMessage());
            $this->assertSame(['bam' => 'upgrade.sql failed'], $exception->failures);
        }
        $this->assertSame(['map'], $updatedModules, 'A failing module does not stop the others');
    }

    public function testUpdateAllReportsAModuleThatCannotBeReadAgainAndAttemptsTheOthers(): void
    {
        $source = $this->createMock(ModuleSource::class);
        $source->method('getList')->willReturn([$this->module('bam', updated: false), $this->module('map', updated: false), $this->module('mbi', updated: false)]);
        $source->method('getDetail')->willReturnCallback(function (string $id): Module {
            if ($id === 'map') {
                throw new \Exception('conf.php unreadable');
            }

            return $this->module($id, updated: false);
        });
        $updatedModules = [];
        $source->method('update')->willReturnCallback(function (string $id) use (&$updatedModules): Module {
            $updatedModules[] = $id;

            return $this->module($id, updated: true);
        });

        try {
            $this->service($source)->updateAll(ModuleSource::TYPE);
            $this->fail('The failure must be reported');
        } catch (UpdatesFailedException $exception) {
            $this->assertSame(['map' => 'conf.php unreadable'], $exception->failures);
        }
        $this->assertSame(['bam', 'mbi'], $updatedModules);
    }

    public function testUpdateAllIgnoresUnknownTypes(): void
    {
        $this->assertSame([], $this->service($this->createMock(ModuleSource::class))->updateAll('unknown'));
    }

    public function testUpdateInternalWidgetsAttemptsEveryInternalWidgetThenReturnsTheFailures(): void
    {
        $source = $this->createMock(WidgetSource::class);
        $source->expects($this->once())->method('getList')->with(null, true, null)->willReturn([
            $this->module('grid-map', updated: true, internal: true),
            $this->module('third-party', updated: false),
            $this->module('single-metric', updated: true, internal: true),
        ]);
        $updatedWidgets = [];
        $source->method('update')->willReturnCallback(function (string $id) use (&$updatedWidgets): Module {
            if ($id === 'grid-map') {
                throw new \Exception('Unknown type : compare found in configuration file');
            }
            $updatedWidgets[] = $id;

            return $this->module($id, updated: true, internal: true);
        });

        $failures = $this->service($source, WidgetSource::TYPE)->updateInternalWidgets();

        $this->assertSame(['grid-map: Unknown type : compare found in configuration file'], $failures);
        $this->assertSame(['single-metric'], $updatedWidgets, 'A failing widget does not stop the others, and only internal ones are updated');
    }

    public function testUpdateInternalWidgetsReportsAWidgetWithAnUnreadableConfigurationFileWithoutUpdatingIt(): void
    {
        $unreadable = $this->module('grid-map', updated: true);
        $unreadable->setConfigurationError('unreadable www/widgets/grid-map/configs.xml: expected \'>\'');
        $source = $this->createMock(WidgetSource::class);
        $source->method('getList')->willReturn([$unreadable, $this->module('single-metric', updated: true, internal: true)]);
        $source->expects($this->once())->method('update')->with('single-metric')->willReturn($this->module('single-metric', updated: true, internal: true));

        $this->assertSame(
            ['unreadable www/widgets/grid-map/configs.xml: expected \'>\''],
            $this->service($source, WidgetSource::TYPE)->updateInternalWidgets(),
        );
    }

    public function testUpdateInternalWidgetsReturnsNoFailureWhenEveryWidgetIsUpdated(): void
    {
        $source = $this->createMock(WidgetSource::class);
        $source->method('getList')->willReturn([$this->module('grid-map', updated: true, internal: true)]);
        $source->expects($this->once())->method('update')->with('grid-map')->willReturn($this->module('grid-map', updated: true, internal: true));

        $this->assertSame([], $this->service($source, WidgetSource::TYPE)->updateInternalWidgets());
    }

    public function testInstallInternalWidgetsInstallsOnlyTheInternalOnes(): void
    {
        $source = $this->createMock(WidgetSource::class);
        $source->expects($this->once())->method('getList')->with(null, false, null)->willReturn([
            $this->module('grid-map', updated: false, internal: true),
            $this->module('third-party', updated: false),
        ]);
        $source->expects($this->once())->method('install')->with('grid-map');

        $this->service($source, WidgetSource::TYPE)->installInternalWidgets();
    }

    public function testInstallInternalWidgetsRefusesAnUnreadableWidgetBeforeInstallingAny(): void
    {
        $unreadable = $this->module('grid-map', updated: false);
        $unreadable->setConfigurationError('unreadable www/widgets/grid-map/configs.xml: expected \'>\'');
        $source = $this->createMock(WidgetSource::class);
        $source->method('getList')->willReturn([$this->module('engine-status', updated: false, internal: true), $unreadable]);
        $source->expects($this->never())->method('install');

        $this->expectException(UnreadableWidgetConfigurationException::class);
        $this->expectExceptionMessage('unreadable www/widgets/grid-map/configs.xml: expected \'>\'');

        $this->service($source, WidgetSource::TYPE)->installInternalWidgets();
    }

    private function service(ModuleSource|WidgetSource $source, string $type = ModuleSource::TYPE): CentreonModuleService
    {
        return new class (new \Pimple\Psr11\Container(new \Pimple\Container()), $source, $type) extends CentreonModuleService {
            public function __construct(
                ContainerInterface $services,
                private readonly ModuleSource|WidgetSource $source,
                private readonly string $type,
            ) {
                parent::__construct($services);
            }

            protected function initSources(ContainerInterface $services): void
            {
                $this->sources = [$this->type => $this->source];
            }
        };
    }

    private function module(string $id, bool $updated, bool $internal = false): Module
    {
        $module = new Module();
        $module->setId($id);
        $module->setInstalled(true);
        $module->setUpdated($updated);
        $module->setName($id);
        $module->setInternal($internal);

        return $module;
    }
}
