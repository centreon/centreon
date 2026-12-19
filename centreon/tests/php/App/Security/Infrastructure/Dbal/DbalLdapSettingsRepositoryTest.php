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

namespace Tests\App\Security\Infrastructure\Dbal;

use App\Security\Infrastructure\Dbal\DbalLdapSettingsRepository;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalLdapSettingsRepositoryTest extends KernelTestCase
{
    private Connection $connection;

    private DbalLdapSettingsRepository $repository;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;
        $this->connection->executeStatement("DELETE FROM options WHERE `key` = 'ldap_auth_enable'");

        $this->repository = new DbalLdapSettingsRepository($this->connection);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideValues(): iterable
    {
        yield 'enabled' => ['1', true];

        yield 'disabled' => ['0', false];

        yield 'empty' => ['', false];
    }

    #[DataProvider('provideValues')]
    public function testItReadsTheOption(string $value, bool $isEnabled): void
    {
        $this->connection->insert('options', ['`key`' => 'ldap_auth_enable', 'value' => $value]);

        self::assertSame($isEnabled, $this->repository->isAuthenticationEnabled());
    }

    public function testItTakesAMissingOptionAsDisabled(): void
    {
        self::assertFalse($this->repository->isAuthenticationEnabled());
    }
}
