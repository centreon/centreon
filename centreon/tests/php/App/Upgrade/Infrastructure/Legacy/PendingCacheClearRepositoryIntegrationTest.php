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

namespace Tests\App\Upgrade\Infrastructure\Legacy;

use Adaptation\Database\Connection\Collection\QueryParameters;
use Adaptation\Database\Connection\Model\ConnectionConfig;
use Adaptation\Database\Connection\ValueObject\QueryParameter;
use CentreonLegacy\Core\Cache\PendingCacheClearRepository;
use PHPUnit\Framework\TestCase;

/**
 * The Extension Manager keeps the cache clear a batch deferred in the configuration database.
 * Under tests/php/App for its Infrastructure suite, the one with a database.
 */
final class PendingCacheClearRepositoryIntegrationTest extends TestCase
{
    private \CentreonDB $db;

    private PendingCacheClearRepository $pendingCacheClear;

    protected function setUp(): void
    {
        $this->db = new \CentreonDB(connectionConfig: new ConnectionConfig(
            host: $this->env('hostCentreon'),
            user: $this->env('user'),
            password: $this->env('password'),
            databaseNameConfiguration: $this->env('db'),
            databaseNameRealTime: $this->env('dbcstg'),
            port: (int) $this->env('port'),
        ));
        $this->pendingCacheClear = new PendingCacheClearRepository($this->db);
        $this->pendingCacheClear->forget();
    }

    protected function tearDown(): void
    {
        $this->pendingCacheClear->forget();
    }

    public function testMarksOnceThenForgets(): void
    {
        self::assertFalse($this->pendingCacheClear->isPending());

        $this->pendingCacheClear->markPending();
        $this->pendingCacheClear->markPending();

        self::assertTrue($this->pendingCacheClear->isPending());
        self::assertSame(1, $this->countRows(), 'Marking it again must not add a row');

        $this->pendingCacheClear->forget();

        self::assertFalse($this->pendingCacheClear->isPending());
        self::assertSame(0, $this->countRows());
    }

    private function countRows(): int
    {
        $count = $this->db->fetchOne(
            'SELECT COUNT(*) FROM `options` WHERE `key` = :key',
            QueryParameters::create([QueryParameter::string('key', PendingCacheClearRepository::KEY)])
        );
        self::assertIsNumeric($count);

        return (int) $count;
    }

    private function env(string $name): string
    {
        $value = $_ENV[$name] ?? null;
        self::assertIsString($value);

        return $value;
    }
}
