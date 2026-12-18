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

namespace Tests\Core\Integration\Menu;

use Adaptation\Database\Connection\Model\ConnectionConfig;
use Centreon\Infrastructure\DatabaseConnection;
use Centreon\Infrastructure\Menu\MenuRepositoryRDB;
use PHPUnit\Framework\TestCase;
use Webmozart\Assert\Assert;

/**
 * Turning a central into a remote server hides Administration > Images (page 511), and turning it back shows it
 * again, through both the menu repository and the SQL scripts. Each test runs in a transaction it rolls back.
 */
final class RemoteServerImagesMenuIntegrationTest extends TestCase
{
    private const IMAGES_PAGE = 511;
    private const SQL_DIRECTORY = __DIR__ . '/../../../../../src/Centreon/Infrastructure/Resources/sql';

    private DatabaseConnection $db;

    protected function setUp(): void
    {
        $this->db = new DatabaseConnection(new ConnectionConfig(
            host: self::env('hostCentreon'),
            user: self::env('user'),
            password: self::env('password'),
            databaseNameConfiguration: self::env('db'),
            databaseNameRealTime: self::env('dbcstg'),
            port: (int) self::env('port'),
        ));
        $this->db->startTransaction();
        self::assertSame(1, $this->countImagesMenus(), 'The test database must hold the Images menu.');
    }

    protected function tearDown(): void
    {
        if ($this->db->isTransactionActive()) {
            $this->db->rollBackTransaction();
        }
        parent::tearDown();
    }

    public function testTheMenuRepositoryHidesThenShowsTheImagesMenu(): void
    {
        $repository = new MenuRepositoryRDB($this->db);

        $repository->disableCentralMenus();
        self::assertSame('0', $this->imagesMenuShown());

        $repository->enableCentralMenus();
        self::assertSame('1', $this->imagesMenuShown());
    }

    public function testTheMenuScriptsHideThenShowTheImagesMenu(): void
    {
        $this->runScript('disablemenus.sql');
        self::assertSame('0', $this->imagesMenuShown());

        $this->runScript('enablemenus.sql');
        self::assertSame('1', $this->imagesMenuShown());
    }

    /**
     * As TopologyRepository runs it: the whole file in one statement.
     */
    private function runScript(string $file): void
    {
        $sql = file_get_contents(self::SQL_DIRECTORY . '/' . $file);
        Assert::string($sql);
        $statement = $this->db->prepare($sql);
        $statement->execute();
        while ($statement->nextRowset()) {
            // every statement of the file runs
        }
        $statement->closeCursor();
    }

    private function imagesMenuShown(): string
    {
        $shown = $this->db->query('SELECT topology_show FROM topology WHERE topology_page = ' . self::IMAGES_PAGE)->fetchColumn();
        Assert::string($shown);

        return $shown;
    }

    private function countImagesMenus(): int
    {
        $count = $this->db->query('SELECT COUNT(*) FROM topology WHERE topology_page = ' . self::IMAGES_PAGE . " AND topology_url = '/administration/images'")->fetchColumn();
        Assert::integerish($count);

        return (int) $count;
    }

    private static function env(string $name): string
    {
        $value = $_ENV[$name] ?? $_SERVER[$name] ?? null;
        Assert::string($value, "The {$name} variable of the test database is not set.");

        return $value;
    }
}
