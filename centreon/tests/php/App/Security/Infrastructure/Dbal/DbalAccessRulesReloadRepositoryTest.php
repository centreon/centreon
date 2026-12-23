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

use App\Security\Domain\Aggregate\ConnectedUser;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Infrastructure\Dbal\ConnectedUserTransformer;
use App\Security\Infrastructure\Dbal\DbalAccessRulesReloadRepository;
use App\Shared\Domain\Collection;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalAccessRulesReloadRepositoryTest extends KernelTestCase
{
    private Connection $connection;

    private DbalAccessRulesReloadRepository $repository;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;
        $this->connection->executeStatement('DELETE FROM session');

        $this->repository = new DbalAccessRulesReloadRepository($connection, new ConnectedUserTransformer());
    }

    public function testItGathersTheSessionsOfAUserInTheOrderOfTheNames(): void
    {
        $zoe = $this->insertUser('zoe');
        $adam = $this->insertUser('adam');
        $this->insertSession($zoe, 1_700_000_600);
        $this->insertSession($adam, 1_700_000_900, '1');
        $this->insertSession($adam, 1_700_000_300);

        self::assertEquals(
            [
                new ConnectedUser(new UserId($adam), 'adam', 2, new \DateTimeImmutable('@1700000900'), true),
                new ConnectedUser(new UserId($zoe), 'zoe', 1, new \DateTimeImmutable('@1700000600'), false),
            ],
            $this->repository->findConnectedUsers()->toArray(),
        );
    }

    public function testItRefreshesTheSessionsOfTheGivenUsersOrOfEveryone(): void
    {
        [$first, $second] = [$this->insertUser('first'), $this->insertUser('second')];
        array_map($this->insertSession(...), [$first, $first, $second]);

        $this->repository->refreshSessions(new Collection([new UserId($first)], UserId::class));
        self::assertSame([$first, $first], $this->findUsersToRefresh());

        $this->repository->refreshSessions(null);
        self::assertSame([$first, $first, $second], $this->findUsersToRefresh());
    }

    private function insertUser(string $name): int
    {
        $this->connection->insert('contact', ['contact_name' => $name, 'contact_alias' => $name, 'contact_admin' => '0']);

        return (int) $this->connection->lastInsertId();
    }

    private function insertSession(int $userId, int $lastReload = 1_700_000_000, string $updateAcl = '0'): void
    {
        $this->connection->insert('session', [
            'session_id' => bin2hex(random_bytes(16)),
            'user_id' => $userId,
            'last_reload' => $lastReload,
            'update_acl' => $updateAcl,
        ]);
    }

    /**
     * @return list<int>
     */
    private function findUsersToRefresh(): array
    {
        /** @var list<int|string> $ids */
        $ids = $this->connection->fetchFirstColumn("SELECT user_id FROM session WHERE update_acl = '1' ORDER BY user_id");

        return array_map(intval(...), $ids);
    }
}
