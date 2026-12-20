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

namespace Tests\Core\Integration\Media\Infrastructure\Repository;

use Adaptation\Database\Connection\Model\ConnectionConfig;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Infrastructure\Dbal\DbalAccessGroupRepository;
use App\Security\Infrastructure\Dbal\DbalResourceAccessRepository;
use Centreon\Domain\Contact\Contact;
use Centreon\Domain\RequestParameters\RequestParameters;
use Centreon\Infrastructure\DatabaseConnection;
use Centreon\Infrastructure\RequestParameters\SqlRequestParametersTranslator;
use Core\Media\Infrastructure\Repository\DbReadImageFolderRepository;
use Core\Security\AccessGroup\Infrastructure\Repository\DbReadAccessGroupRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Webmozart\Assert\Assert;

/**
 * The page shows the folder management actions from the Core answer (FindUserPermissions), and the API
 * authorizes them from the new access scope: both must tell the same users they have access to all image
 * folders. The rows are committed, since the two paths read through separate connections, and removed after
 * each test.
 */
final class ImageFolderAccessAgreementIntegrationTest extends TestCase
{
    private const TAG_PREFIX = 'img-acl-agreement-';

    private Connection $connection;

    private DatabaseConnection $legacyConnection;

    private string $tag;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection([
            'driver' => 'pdo_mysql',
            'host' => self::env('hostCentreon'),
            'port' => (int) self::env('port'),
            'user' => self::env('user'),
            'password' => self::env('password'),
            'dbname' => self::env('db'),
            'charset' => 'utf8mb4',
        ]);
        $this->legacyConnection = new DatabaseConnection(new ConnectionConfig(
            host: self::env('hostCentreon'),
            user: self::env('user'),
            password: self::env('password'),
            databaseNameConfiguration: self::env('db'),
            databaseNameRealTime: self::env('dbcstg'),
            port: (int) self::env('port'),
        ));
        $this->tag = self::TAG_PREFIX . bin2hex(random_bytes(5));
    }

    protected function tearDown(): void
    {
        $like = self::TAG_PREFIX . '%';
        // the relations go with their rows (ON DELETE CASCADE)
        $this->connection->executeStatement('DELETE FROM acl_resources WHERE acl_res_name LIKE ?', [$like]);
        $this->connection->executeStatement('DELETE FROM acl_groups WHERE acl_group_name LIKE ?', [$like]);
        $this->connection->executeStatement('DELETE FROM contactgroup WHERE cg_name LIKE ?', [$like]);
        $this->connection->executeStatement('DELETE FROM contact WHERE contact_alias LIKE ?', [$like]);
        $this->connection->close();
    }

    /**
     * @return iterable<string, array{bool, bool, bool, bool, bool}>
     */
    public static function provideAccessRules(): iterable
    {
        // [has an access group, group active, through a contact group, resource active, all folders expected]
        yield 'an active group of the contact' => [true, true, false, true, true];

        yield 'an active group reached through a contact group' => [true, true, true, true, true];

        yield 'a deactivated group' => [true, false, false, true, false];

        yield 'a deactivated group reached through a contact group' => [true, false, true, true, false];

        yield 'a deactivated resource' => [true, true, false, false, false];

        yield 'no group at all' => [false, true, false, true, false];
    }

    #[DataProvider('provideAccessRules')]
    public function testTheCoreAnswerAndTheAccessScopeAgree(
        bool $withGroup,
        bool $groupActive,
        bool $throughContactGroup,
        bool $resourceActive,
        bool $expected,
    ): void {
        $contactId = $this->insertContact();
        if ($withGroup) {
            $this->grantAllImageFolders($contactId, $groupActive, $throughContactGroup, $resourceActive);
        }

        self::assertSame($expected, $this->coreAnswer($contactId), 'The Core answer (FindUserPermissions)');
        self::assertSame($expected, $this->accessScopeAnswer($contactId), 'The access scope (API voter)');
    }

    private function coreAnswer(int $contactId): bool
    {
        $translator = new SqlRequestParametersTranslator(new RequestParameters());
        $contact = (new Contact())->setId($contactId);
        $groups = (new DbReadAccessGroupRepository($this->legacyConnection, $translator))->findByContact($contact);

        return (new DbReadImageFolderRepository($this->legacyConnection, $translator))->hasAccessToAllImageFolders($groups);
    }

    private function accessScopeAnswer(int $contactId): bool
    {
        $repository = new DbalResourceAccessRepository($this->connection, $this->connection, new DbalAccessGroupRepository($this->connection));

        return $repository->findImageFolderAccessScope(new UserId($contactId))->isUnrestricted();
    }

    private function insertContact(): int
    {
        $this->connection->insert('contact', [
            'contact_name' => $this->tag,
            'contact_alias' => $this->tag,
            'contact_admin' => '0',
            'contact_register' => '1',
            'contact_activate' => '1',
            'contact_email' => "{$this->tag}@email.com",
        ]);

        return $this->lastId();
    }

    private function grantAllImageFolders(int $contactId, bool $groupActive, bool $throughContactGroup, bool $resourceActive): void
    {
        $this->connection->insert('acl_groups', [
            'acl_group_name' => $this->tag,
            'acl_group_alias' => $this->tag,
            'acl_group_activate' => $groupActive ? '1' : '0',
        ]);
        $groupId = $this->lastId();

        if ($throughContactGroup) {
            $this->connection->insert('contactgroup', ['cg_name' => $this->tag, 'cg_alias' => $this->tag, 'cg_activate' => '1']);
            $contactGroupId = $this->lastId();
            $this->connection->insert('contactgroup_contact_relation', ['contact_contact_id' => $contactId, 'contactgroup_cg_id' => $contactGroupId]);
            $this->connection->insert('acl_group_contactgroups_relations', ['acl_group_id' => $groupId, 'cg_cg_id' => $contactGroupId]);
        } else {
            $this->connection->insert('acl_group_contacts_relations', ['acl_group_id' => $groupId, 'contact_contact_id' => $contactId]);
        }

        $this->connection->insert('acl_resources', [
            'acl_res_name' => $this->tag,
            'acl_res_alias' => $this->tag,
            'acl_res_activate' => $resourceActive ? '1' : '0',
            'all_image_folders' => '1',
        ]);
        $this->connection->insert('acl_res_group_relations', ['acl_res_id' => $this->lastId(), 'acl_group_id' => $groupId]);
    }

    private function lastId(): int
    {
        $id = $this->connection->lastInsertId();
        Assert::integerish($id);

        return (int) $id;
    }

    private static function env(string $name): string
    {
        $value = $_ENV[$name] ?? $_SERVER[$name] ?? null;
        Assert::string($value, "The {$name} variable of the test database is not set.");

        return $value;
    }
}
