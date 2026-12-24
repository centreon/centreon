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

namespace Tests\CentreonModule\Infrastructure\Source;

use Centreon\Infrastructure\Service\CentreonDBManagerService;
use CentreonLegacy\Core\Configuration\Configuration;
use CentreonLegacy\ServiceProvider as LegacyServiceProvider;
use CentreonModule\Domain\Repository\WidgetModelsRepository;
use CentreonModule\Infrastructure\Entity\Module;
use CentreonModule\Infrastructure\Source\WidgetSource;
use PHPUnit\Framework\TestCase;
use Pimple\Container;
use Pimple\Psr11\Container as Psr11Container;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;

final class WidgetSourceTest extends TestCase
{
    private string $centreonPath;

    private WidgetSource $source;

    protected function setUp(): void
    {
        $this->centreonPath = sys_get_temp_dir() . '/' . uniqid('centreon_', true) . '/';
        $filesystem = new Filesystem();
        $filesystem->dumpFile(
            $this->centreonPath . 'www/widgets/engine-status/configs.xml',
            '<configs><title>Engine status</title><author>Centreon</author><description>Engine</description><keywords>engine</keywords></configs>',
        );
        $filesystem->dumpFile($this->centreonPath . 'www/widgets/grid-map/configs.xml', '<configs><title>Grid map</title');

        $repository = $this->createMock(WidgetModelsRepository::class);
        $repository->method('getAllWidgetsVersion')->willReturn(['engine-status' => null, 'grid-map' => null]);
        $dbManager = $this->createMock(CentreonDBManagerService::class);
        $dbManager->method('getRepository')->willReturn($repository);
        $configuration = $this->createMock(Configuration::class);
        $configuration->method('get')->willReturn($this->centreonPath);

        $container = new Container();
        $container[\Centreon\ServiceProvider::CENTREON_DB_MANAGER] = $dbManager;
        $container['finder'] = $container->factory(static fn (): Finder => new Finder());
        $container['configuration'] = $configuration;
        foreach ([
            LegacyServiceProvider::CENTREON_LEGACY_WIDGET_INSTALLER,
            LegacyServiceProvider::CENTREON_LEGACY_WIDGET_UPGRADER,
            LegacyServiceProvider::CENTREON_LEGACY_WIDGET_REMOVER,
        ] as $service) {
            $container[$service] = static fn (): \stdClass => new \stdClass();
        }

        $this->source = new WidgetSource(new Psr11Container($container));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->centreonPath);
    }

    public function testAnUnreadableConfigurationFileDoesNotHideTheOtherWidgets(): void
    {
        $widgets = $this->source->getList(null, true);

        self::assertSame(['engine-status', 'grid-map'], array_map(static fn (Module $widget): string => $widget->getId(), $widgets));
        self::assertNull($widgets[0]->getConfigurationError());
        self::assertTrue($widgets[1]->isInstalled());
    }

    public function testAnUnreadableConfigurationFileNamesTheFileAndTheReason(): void
    {
        $error = $this->source->getList()[1]->getConfigurationError();

        self::assertIsString($error);
        // The reason is libxml's first error, worded by its version.
        self::assertMatchesRegularExpression(
            '#^unreadable configs\.xml \(' . preg_quote($this->centreonPath, '#') . 'www/widgets/grid-map/configs\.xml\): \S#',
            $error,
        );
    }

    public function testTheDetailOfAWidgetWithAnUnreadableConfigurationFileReportsIt(): void
    {
        $widget = $this->source->getDetail('grid-map');

        self::assertInstanceOf(Module::class, $widget);
        self::assertNotNull($widget->getConfigurationError());
        self::assertStringContainsString('grid-map', $widget->getName());
    }
}
