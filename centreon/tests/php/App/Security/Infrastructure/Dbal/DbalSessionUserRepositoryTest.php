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

use App\Security\Domain\Aggregate\UserId;
use App\Security\Infrastructure\Dbal\DbalSessionUserRepository;
use App\Security\Infrastructure\Dbal\SessionUserTransformer;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\App\Security\Infrastructure\WebSessionFixtures;

final class DbalSessionUserRepositoryTest extends KernelTestCase
{
    use WebSessionFixtures;

    private DbalSessionUserRepository $repository;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        $this->repository = new DbalSessionUserRepository($this->connection, new SessionUserTransformer(), isCloudPlatform: false);
    }

    public function testItFindsAUser(): void
    {
        $userId = $this->createContact('directory-user', authType: 'ldap', ldapLastSync: 1_690_000_000);

        $user = $this->repository->find(new UserId($userId));

        self::assertNotNull($user);
        self::assertSame($userId, $user->id->value);
        self::assertSame('directory-user', $user->name);
        self::assertFalse($user->isAdmin);
        self::assertTrue($user->isEnabled);
        self::assertTrue($user->isLdap);
        self::assertSame(1_690_000_000, $user->lastLdapSynchronization?->getTimestamp());
    }

    public function testOnACloudPlatformItFindsTheCloudAdministrators(): void
    {
        $repository = new DbalSessionUserRepository($this->connection, new SessionUserTransformer(), isCloudPlatform: true);
        $memberId = $this->createContact('cloud-admin');
        $this->makeCloudAdmin($memberId);
        $groupMemberId = $this->createContact('cloud-admin-by-contact-group');
        $this->makeCloudAdmin($groupMemberId, throughContactGroup: true);
        $disabledGroupMemberId = $this->createContact('disabled-group-member');
        $this->makeCloudAdmin($disabledGroupMemberId, isGroupEnabled: false);
        $userId = $this->createContact('tenant-user');

        $member = $repository->find(new UserId($memberId));
        self::assertNotNull($member);
        self::assertTrue($member->isCloudAdmin);
        self::assertFalse($member->isAdmin);
        self::assertTrue($repository->find(new UserId($groupMemberId))?->isCloudAdmin);
        self::assertFalse($repository->find(new UserId($disabledGroupMemberId))?->isCloudAdmin);
        self::assertFalse($repository->find(new UserId($userId))?->isCloudAdmin);
    }

    public function testOffACloudPlatformNobodyIsACloudAdministrator(): void
    {
        $memberId = $this->createContact('cloud-admin');
        $this->makeCloudAdmin($memberId);

        self::assertFalse($this->repository->find(new UserId($memberId))?->isCloudAdmin);
    }

    public function testItFindsADisabledUser(): void
    {
        $userId = $this->createContact('disabled-user', enabled: false);

        self::assertFalse($this->repository->find(new UserId($userId))?->isEnabled);
    }

    public function testItFindsNoUnknownUser(): void
    {
        $unknownId = $this->unknownContactId();

        self::assertNull($this->repository->find(new UserId($unknownId)));
    }

    public function testItRequiresTheSynchronizationOfThatUserOnly(): void
    {
        $userId = $this->createContact('directory-user', authType: 'ldap');
        $otherId = $this->createContact('other-directory-user', authType: 'ldap');

        $this->repository->requireLdapSynchronization(new UserId($userId));

        self::assertSame('1', $this->requiredSync($userId));
        self::assertSame('0', $this->requiredSync($otherId));
    }

    private function requiredSync(int $contactId): mixed
    {
        return $this->connection->fetchOne('SELECT contact_ldap_required_sync FROM contact WHERE contact_id = :id', ['id' => $contactId]);
    }
}
