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

use App\Security\Application\Command\RequestLdapSynchronizationCommand;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Repository\UserSessionRepository;
use App\Shared\Application\Command\CommandBus;
use App\Shared\Domain\Collection;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\App\Security\Infrastructure\WebSessionFixtures;

/**
 * The LDAP synchronization request run through the command bus of the application, whose transaction holds both of
 * its writes.
 */
final class RequestLdapSynchronizationTransactionTest extends KernelTestCase
{
    use WebSessionFixtures;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;
        $this->connection->executeStatement("DELETE FROM options WHERE `key` = 'ldap_auth_enable'");
        $this->connection->insert('options', ['`key`' => 'ldap_auth_enable', 'value' => '1']);
    }

    public function testTheFlagIsRolledBackWhenTheSessionsCannotEnd(): void
    {
        $userId = $this->createContact('ldap-user', authType: 'ldap');
        $this->createWebSession($userId);
        self::getContainer()->set(UserSessionRepository::class, new class () implements UserSessionRepository {
            public function findAll(): Collection
            {
                throw new \LogicException('The listing is not read here.');
            }

            public function deleteByUser(UserId $userId): int
            {
                throw new \RuntimeException('The sessions could not be deleted.');
            }
        });
        $commandBus = self::getContainer()->get(CommandBus::class);
        self::assertInstanceOf(CommandBus::class, $commandBus);

        try {
            $commandBus->execute(new RequestLdapSynchronizationCommand(new UserId($userId), new ActingUser(new UserId(1), true)));
            self::fail('The failure to end the sessions must surface.');
        } catch (\RuntimeException $exception) {
            self::assertSame('The sessions could not be deleted.', $exception->getMessage());
        }

        // the flag written before the failure did not outlive it
        self::assertSame('0', $this->connection->fetchOne('SELECT contact_ldap_required_sync FROM contact WHERE contact_id = :id', ['id' => $userId]));
        self::assertSame(1, $this->sessionCount($userId));
    }
}
