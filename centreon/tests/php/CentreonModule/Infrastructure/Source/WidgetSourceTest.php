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
use CentreonModule\Infrastructure\Source\UnreadableWidgetConfigurationException;
use CentreonModule\Infrastructure\Source\WidgetSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Pimple\Container;
use Pimple\Psr11\Container as Psr11Container;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;

final class WidgetSourceTest extends TestCase
{
    private string $centreonPath;

    private WidgetSource $source;

    /** @var list<string> */
    private array $journal = [];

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
            LegacyServiceProvider::CENTREON_LEGACY_WIDGET_INSTALLER => 'install',
            LegacyServiceProvider::CENTREON_LEGACY_WIDGET_UPGRADER => 'upgrade',
            LegacyServiceProvider::CENTREON_LEGACY_WIDGET_REMOVER => 'remove',
        ] as $service => $action) {
            $container[$service] = fn (): \Closure => fn (string $widget): object => $this->script($action, $widget);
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

    public function testAnInstalledWidgetWithAnUnreadableConfigurationFileIsNotOfferedForUpdate(): void
    {
        self::assertTrue($this->source->getList()[1]->isUpdated());
        self::assertSame([], $this->source->getList(null, true, false));
    }

    public function testAWidgetWithAnUnreadableConfigurationFileIsListedAsNotInstalled(): void
    {
        (new Filesystem())->dumpFile($this->centreonPath . 'www/widgets/new-widget/configs.xml', '');

        $widget = $this->source->getDetail('new-widget');

        self::assertInstanceOf(Module::class, $widget);
        self::assertNotNull($widget->getConfigurationError());
        self::assertFalse($widget->isInstalled());
        self::assertFalse($widget->isUpdated());
    }

    public function testAConfigurationFileWithoutTitleIsUnreadable(): void
    {
        (new Filesystem())->dumpFile($this->centreonPath . 'www/widgets/grid-map/configs.xml', '<configs><author>Centreon</author></configs>');

        self::assertSame('unreadable www/widgets/grid-map/configs.xml: no title', $this->source->getDetail('grid-map')?->getConfigurationError());
    }

    public function testTheReasonIsTheErrorOfTheConfigurationFileItself(): void
    {
        $useInternalErrors = libxml_use_internal_errors(true);
        simplexml_load_string('<earlier');

        try {
            $error = $this->source->getDetail('grid-map')?->getConfigurationError();
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($useInternalErrors);
        }

        self::assertSame($this->readingError('<configs><title>Grid map</title'), $error);
    }

    public function testTheLibxmlErrorHandlingIsRestored(): void
    {
        $this->source->getList();

        self::assertFalse(libxml_use_internal_errors());
    }

    public function testTheDetailIsTheOneOfTheRequestedWidget(): void
    {
        $this->source->getDetail('grid-map');

        self::assertSame('engine-status', $this->source->getDetail('engine-status')?->getId());
    }

    public function testAWidgetWithAnUnreadableConfigurationFileIsNotInternal(): void
    {
        self::assertFalse($this->source->getDetail('grid-map')?->isInternal());
    }

    public function testTheDetailOfAReadableWidgetHasNoError(): void
    {
        $widget = $this->source->getDetail('engine-status');

        self::assertSame('Engine status', $widget?->getName());
        self::assertNull($widget->getConfigurationError());
    }

    #[DataProvider('provideActions')]
    public function testAWidgetWithAnUnreadableConfigurationFileCannotBeChanged(string $action): void
    {
        $this->expectException(UnreadableWidgetConfigurationException::class);
        $this->expectExceptionMessage('unreadable www/widgets/grid-map/configs.xml: ');

        $this->source->{$action}('grid-map');
    }

    #[DataProvider('provideActions')]
    public function testAReadableWidgetCanBeChanged(string $action): void
    {
        $this->source->{$action}('engine-status');

        self::assertSame(['engine-status'], $this->journal);
    }

    public function testAConfigurationPathThatIsADirectoryIsUnreadable(): void
    {
        (new Filesystem())->mkdir($this->centreonPath . 'www/widgets/folder-widget/configs.xml');

        self::assertSame('unreadable www/widgets/folder-widget/configs.xml: not a file', $this->source->getDetail('folder-widget')?->getConfigurationError());
        self::assertContains('folder-widget', array_map(static fn (Module $widget): string => $widget->getId(), $this->source->getList()));
    }

    public function testAFileThatCannotBeReadIsReportedWithoutItsAbsolutePath(): void
    {
        if (posix_geteuid() === 0) {
            self::markTestSkipped('root reads any file');
        }
        chmod($this->centreonPath . 'www/widgets/grid-map/configs.xml', 0000);

        $error = $this->source->getDetail('grid-map')?->getConfigurationError();

        self::assertSame('unreadable www/widgets/grid-map/configs.xml: permission denied', $error);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideActions(): iterable
    {
        yield 'install' => ['install'];

        yield 'update' => ['update'];

        yield 'remove' => ['remove'];
    }

    public function testAnUnreadableConfigurationFileNamesTheFileAndTheReason(): void
    {
        $error = $this->source->getList()[1]->getConfigurationError();

        self::assertSame($this->readingError('<configs><title>Grid map</title'), $error);
    }

    public function testTheDetailOfAWidgetWithAnUnreadableConfigurationFileReportsIt(): void
    {
        $widget = $this->source->getDetail('grid-map');

        self::assertInstanceOf(Module::class, $widget);
        self::assertNotNull($widget->getConfigurationError());
        self::assertSame($widget->getConfigurationError(), $widget->getName());
    }

    /**
     * The installer, upgrader or remover of a widget: it records its run.
     */
    private function script(string $action, string $widget): object
    {
        $record = function () use ($widget): bool {
            $this->journal[] = $widget;

            return true;
        };

        return new class ($action, $record) {
            public function __construct(private readonly string $action, private readonly \Closure $record)
            {
            }

            public function __call(string $method, array $arguments): bool
            {
                return $method === $this->action && ($this->record)();
            }
        };
    }

    /**
     * libxml words its errors by version.
     */
    private function readingError(string $content): string
    {
        $useInternalErrors = libxml_use_internal_errors(true);
        simplexml_load_string($content);
        $reason = trim(libxml_get_errors()[0]->message);
        libxml_clear_errors();
        libxml_use_internal_errors($useInternalErrors);

        return 'unreadable www/widgets/grid-map/configs.xml: ' . $reason;
    }
}
