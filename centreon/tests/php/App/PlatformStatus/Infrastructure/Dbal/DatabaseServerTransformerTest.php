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

namespace Tests\App\PlatformStatus\Infrastructure\Dbal;

use App\PlatformStatus\Domain\Model\Databases\DatabaseRoleEnum;
use App\PlatformStatus\Domain\Model\Databases\DatabaseServer;
use App\PlatformStatus\Infrastructure\Dbal\DatabaseServerTransformer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DatabaseServerTransformerTest extends TestCase
{
    /**
     * @return iterable<string, array{array<string, string>, string, string}>
     */
    public static function provideEngines(): iterable
    {
        yield 'MariaDB' => [['version' => '11.8.10-MariaDB-log', 'version_comment' => 'MariaDB Server'], 'MariaDB', '11.8.10'];

        yield 'MariaDB, told by its comment only' => [['version' => '11.8.10', 'version_comment' => 'mariadb.org binary distribution'], 'MariaDB', '11.8.10'];

        yield 'MySQL' => [['version' => '8.4.3', 'version_comment' => 'MySQL Community Server - GPL'], 'MySQL', '8.4.3'];

        yield 'Percona' => [['version' => '8.4.3-3', 'version_comment' => 'Percona Server (GPL)'], 'Percona Server', '8.4.3'];
    }

    /**
     * @param array<string, string> $variables
     */
    #[DataProvider('provideEngines')]
    public function testItTellsTheEngine(array $variables, string $engine, string $version): void
    {
        $server = $this->transform(variables: $variables);

        self::assertSame([$engine, $version], [$server->engine, $server->version]);
    }

    /**
     * @return iterable<string, array{array<string, string>, float|null}>
     */
    public static function provideReads(): iterable
    {
        yield 'before any read' => [[], null];

        yield 'mostly from memory' => [['Innodb_buffer_pool_read_requests' => '100', 'Innodb_buffer_pool_reads' => '25'], 0.75];

        yield 'more often from the disk than asked' => [['Innodb_buffer_pool_read_requests' => '10', 'Innodb_buffer_pool_reads' => '25'], 0.0];
    }

    /**
     * @param array<string, string> $statuses
     */
    #[DataProvider('provideReads')]
    public function testItTellsTheShareOfTheReadsServedFromMemory(array $statuses, ?float $expected): void
    {
        self::assertSame($expected, $this->transform(statuses: $statuses)->memoryHitRate);
    }

    /**
     * @param array<string, string> $statuses
     * @param array<string, string> $variables
     */
    private function transform(array $statuses = [], array $variables = ['version' => '8.4.3']): DatabaseServer
    {
        return (new DatabaseServerTransformer())->transform([
            'roles' => [DatabaseRoleEnum::Monitoring],
            'statuses' => $statuses,
            'variables' => $variables,
            'readAt' => new \DateTimeImmutable('2027-01-02T12:00:00+00:00'),
        ]);
    }
}
