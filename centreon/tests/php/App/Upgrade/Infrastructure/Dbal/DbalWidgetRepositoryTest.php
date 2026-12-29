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

namespace Tests\App\Upgrade\Infrastructure\Dbal;

use App\Upgrade\Infrastructure\Dbal\DbalWidgetRepository;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Filesystem\Filesystem;

final class DbalWidgetRepositoryTest extends TestCase
{
    private Connection&MockObject $configConnection;

    private Filesystem $filesystem;

    private string $widgetsDir;

    /** @var list<string> */
    private array $transactions = [];

    private DbalWidgetRepository $repository;

    protected function setUp(): void
    {
        $this->configConnection = $this->createMock(Connection::class);
        $this->configConnection
            ->method('transactional')
            ->willReturnCallback(function (\Closure $writes): mixed {
                try {
                    $result = $writes($this->configConnection);
                } catch (\Throwable $exception) {
                    $this->transactions[] = 'rollback';

                    throw $exception;
                }
                $this->transactions[] = 'commit';

                return $result;
            });
        $this->filesystem = new Filesystem();

        $baseTmpDir = sys_get_temp_dir() . '/centreon-widget-test-' . uniqid();
        $this->widgetsDir = $baseTmpDir . '/widgets';

        $this->filesystem->mkdir([$this->widgetsDir]);

        $this->repository = new DbalWidgetRepository(
            $this->configConnection,
            $this->widgetsDir,
            new NullLogger(),
        );
    }

    protected function tearDown(): void
    {
        $this->filesystem->remove(dirname($this->widgetsDir));
    }

    public function testUpdateAllNoInstalledWidgets(): void
    {
        $this->configConnection
            ->method('fetchAllAssociative')
            ->willReturn([]);

        $this->configConnection->expects(self::never())->method('executeStatement');

        $this->repository->updateAll();
    }

    public function testUpdateAllAlreadyUpToDate(): void
    {
        $this->createWidgetConfigFile('my-widget', '1.0.0');

        $this->configConnection
            ->method('fetchAllAssociative')
            ->willReturn([
                ['widget_model_id' => '1', 'directory' => 'my-widget', 'version' => '1.0.0'],
            ]);

        $this->configConnection->expects(self::never())->method('executeStatement');

        $this->repository->updateAll();

        self::assertSame([], $this->transactions);
    }

    public function testUpdateAllUpgradesOutdatedWidget(): void
    {
        $this->createWidgetConfigFile('my-widget', '2.0.0');

        $fetchCallCount = 0;
        $this->configConnection
            ->method('fetchAllAssociative')
            ->willReturnCallback(function () use (&$fetchCallCount): array {
                $fetchCallCount++;
                if ($fetchCallCount === 1) {
                    return [
                        ['widget_model_id' => '1', 'directory' => 'my-widget', 'version' => '1.0.0'],
                    ];
                }

                return [];
            });

        $executedStatements = [];
        $this->configConnection
            ->method('executeStatement')
            ->willReturnCallback(function (string $sql) use (&$executedStatements): int {
                $executedStatements[] = $sql;

                return 1;
            });

        $this->repository->updateAll();

        self::assertTrue(
            $this->containsQuery($executedStatements, 'UPDATE `widget_models`'),
            'Expected widget_models update'
        );
    }

    public function testUpdateAllRefreshesAnInternalWidgetAndItsPreferencesEvenWithoutAVersionChange(): void
    {
        $this->createWidgetConfigFile('engine-status', null, '<preferences><preference label="Title" name="title" defaultValue="" type="text"/></preferences>');
        $statements = $this->fakeDatabase([['widget_model_id' => '1', 'directory' => 'engine-status', 'version' => '']]);

        $this->repository->updateAll();

        self::assertTrue($this->containsQuery(array_filter($statements->getArrayCopy(), is_string(...)), 'UPDATE `widget_models`'), 'Its configuration ships with the platform');
        self::assertTrue($this->containsQuery(array_filter($statements->getArrayCopy(), is_string(...)), 'INSERT INTO `widget_parameters`'), 'So do its preferences');
    }

    public function testUpdateAllRefreshesTheOtherWidgetsWhenOneFailsThenReportsIt(): void
    {
        $this->createWidgetConfigFile('broken', null);
        $this->createWidgetConfigFile('engine-status', null);
        $statements = $this->fakeDatabase(
            [
                ['widget_model_id' => '1', 'directory' => 'broken', 'version' => ''],
                ['widget_model_id' => '2', 'directory' => 'engine-status', 'version' => ''],
            ],
            failingDirectories: ['broken' => 'Deadlock'],
        );

        try {
            $this->repository->updateAll();
            self::fail('Expected the failed widget to be reported');
        } catch (\RuntimeException $exception) {
            self::assertSame('The update of the widgets failed: broken: Deadlock', $exception->getMessage());
            self::assertSame('Deadlock', $exception->getPrevious()?->getMessage());
        }

        self::assertSame(['broken', 'engine-status'], array_column(array_filter($statements->getArrayCopy(), is_array(...)), 'directory'));
        self::assertSame(['rollback', 'commit'], $this->transactions, 'Each widget is written in its own transaction');
    }

    public function testUpdateAllReportsEveryFailedWidgetAndChainsTheFirstFailure(): void
    {
        $this->createWidgetConfigFile('broken', null);
        $this->createWidgetConfigFile('locked', null);
        $this->fakeDatabase(
            [
                ['widget_model_id' => '1', 'directory' => 'broken', 'version' => ''],
                ['widget_model_id' => '2', 'directory' => 'locked', 'version' => ''],
            ],
            failingDirectories: ['broken' => 'Deadlock', 'locked' => 'Lock wait timeout'],
        );

        try {
            $this->repository->updateAll();
            self::fail('Expected the failed widgets to be reported');
        } catch (\RuntimeException $exception) {
            self::assertSame('The update of the widgets failed: broken: Deadlock; locked: Lock wait timeout', $exception->getMessage());
            self::assertSame('Deadlock', $exception->getPrevious()?->getMessage());
        }
    }

    public function testUpdateAllRollsBackAWidgetConfigurationWhenItsPreferencesFail(): void
    {
        $preferences = '<preferences><preference label="Title" name="title" defaultValue="" type="text"/></preferences>';
        $this->createWidgetConfigFile('broken', null, $preferences);
        $this->createWidgetConfigFile('engine-status', null, $preferences);
        $statements = $this->fakeDatabase(
            [
                ['widget_model_id' => '1', 'directory' => 'broken', 'version' => ''],
                ['widget_model_id' => '2', 'directory' => 'engine-status', 'version' => ''],
            ],
            failingPreferencesOf: 1,
        );

        try {
            $this->repository->updateAll();
            self::fail('Expected the failed widget to be reported');
        } catch (\RuntimeException $exception) {
            self::assertSame('The update of the widgets failed: broken: Deadlock', $exception->getMessage());
        }

        self::assertContains('broken', array_column(array_filter($statements->getArrayCopy(), is_array(...)), 'directory'), 'Its configuration was written first');
        self::assertSame(['rollback', 'commit'], $this->transactions, 'The configuration and the preferences of a widget roll back together');
    }

    public function testUpdateAllUpdatesAnExistingPreferenceInPlace(): void
    {
        $this->createWidgetConfigFile('engine-status', null, '<preferences><preference label="New title" name="title" defaultValue="" type="text"/></preferences>');
        $statements = $this->fakeDatabase(
            [['widget_model_id' => '1', 'directory' => 'engine-status', 'version' => '']],
            existingParameters: [['parameter_id' => '7', 'parameter_code_name' => 'title']],
        );

        $this->repository->updateAll();

        $queries = array_filter($statements->getArrayCopy(), is_string(...));
        self::assertTrue($this->containsQuery($queries, 'UPDATE `widget_parameters`'));
        self::assertContains('New title', array_column(array_filter($statements->getArrayCopy(), is_array(...)), 'parameter_name'));
        self::assertFalse($this->containsQuery($queries, 'INSERT INTO `widget_parameters`'), 'Reinserting it would cascade-delete the saved values');
        self::assertFalse($this->containsQuery($queries, 'DELETE FROM `widget_parameters`'), 'Reinserting it would cascade-delete the saved values');
    }

    /**
     * @param list<array{widget_model_id: string, directory: string, version: string}> $installedWidgets
     * @param array<string, string> $failingDirectories the error each widget directory fails its configuration write with
     * @param list<array{parameter_id: string, parameter_code_name: string}> $existingParameters
     * @param int|null $failingPreferencesOf the widget model whose preference insert fails
     *
     * @return \ArrayObject<int, string|array<string, mixed>> the statements run, each followed by its parameters
     */
    private function fakeDatabase(array $installedWidgets, array $failingDirectories = [], array $existingParameters = [], ?int $failingPreferencesOf = null): \ArrayObject
    {
        $this->configConnection
            ->method('fetchAllAssociative')
            ->willReturnCallback(static fn (string $sql): array => match (true) {
                str_contains($sql, 'FROM `widget_models`') => $installedWidgets,
                str_contains($sql, 'FROM `widget_parameters_field_type`') => [['field_type_id' => '1', 'ft_typename' => 'text']],
                str_contains($sql, 'FROM `widget_parameters` WHERE') => $existingParameters,
                default => [],
            });
        $this->configConnection->method('fetchOne')->willReturn('1');

        $statements = new \ArrayObject();
        $this->configConnection
            ->method('executeStatement')
            ->willReturnCallback(static function (string $sql, array $params = []) use ($statements, $failingDirectories, $failingPreferencesOf): int {
                $statements->append($sql);
                $statements->append($params);

                $directory = $params['directory'] ?? null;
                if (is_string($directory) && isset($failingDirectories[$directory])) {
                    throw new \RuntimeException($failingDirectories[$directory]);
                }
                if ($failingPreferencesOf !== null && str_contains($sql, 'INSERT INTO `widget_parameters`') && ($params['widget_model_id'] ?? null) === $failingPreferencesOf) {
                    throw new \RuntimeException('Deadlock');
                }

                return 1;
            });

        return $statements;
    }

    private function createWidgetConfigFile(string $widgetName, ?string $version, string $preferences = ''): void
    {
        $widgetDir = $this->widgetsDir . '/' . $widgetName;
        $this->filesystem->mkdir($widgetDir);
        $versionElement = $version === null ? '' : "<version>{$version}</version>";

        $xml = <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <configs>
                <title>Test Widget</title>
                <description>A test widget</description>
                <author>Test</author>
                <url>./widgets/{$widgetName}/index.php</url>
                {$versionElement}
                {$preferences}
                <autoRefresh>30</autoRefresh>
            </configs>
            XML;

        file_put_contents($widgetDir . '/configs.xml', $xml);
    }

    /**
     * @param string[] $statements
     */
    private function containsQuery(array $statements, string $needle): bool
    {
        foreach ($statements as $statement) {
            if (str_contains($statement, $needle)) {
                return true;
            }
        }

        return false;
    }
}
