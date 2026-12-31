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

namespace Tests\App\Monitoring\Infrastructure\Legacy;

use Doctrine\DBAL\Connection;
use Tests\App\Shared\ApiTestCase;
use Webmozart\Assert\Assert;

/**
 * The cluster status widget picks its host groups with the dashboards' host group selector, the legacy
 * GET /api/latest/monitoring/hostgroups: it must offer a restricted user the host groups their ACL grants only, as
 * GET /api/monitoring/host_groups/health reads them.
 *
 * The legacy endpoint reads the database through its own connection, outside the test's transaction: the
 * fixtures are committed once for the class, under names of their own, and deleted after it.
 */
final class HostGroupSelectorAclTest extends ApiTestCase
{
    private const PASSWORD = 'Centreon!2021';

    /** @var array{granted: int, notGranted: int} */
    private static array $hostGroupIds;

    private static string $tag;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        self::$tag = bin2hex(random_bytes(4));
        $connection = self::setupConnection();
        $connection->beginTransaction();

        try {
            // a call with an API token needs the "Reach API Realtime" right
            $connection->insert('contact', [
                'contact_name' => self::viewer(),
                'contact_alias' => self::viewer(),
                'contact_admin' => '0',
                'contact_register' => '1',
                'contact_activate' => '1',
                'contact_email' => self::viewer() . '@example.com',
                'reach_api_rt' => 1,
            ]);
            $contactId = (int) $connection->lastInsertId();
            $connection->insert('contact_password', [
                'contact_id' => $contactId,
                'password' => password_hash(self::PASSWORD, \PASSWORD_BCRYPT),
                'creation_date' => time(),
            ]);

            $hostGroupIds = [
                'granted' => self::insertHostGroup($connection, 'Granted'),
                'notGranted' => self::insertHostGroup($connection, 'Not granted'),
            ];
            self::$hostGroupIds = $hostGroupIds;

            $connection->insert('acl_groups', [
                'acl_group_name' => 'selector-' . self::$tag,
                'acl_group_alias' => 'selector-' . self::$tag,
                'acl_group_activate' => '1',
            ]);
            $accessGroupId = (int) $connection->lastInsertId();
            $connection->insert('acl_group_contacts_relations', ['acl_group_id' => $accessGroupId, 'contact_contact_id' => $contactId]);
            $connection->insert('acl_resources', [
                'acl_res_name' => 'selector-' . self::$tag,
                'acl_res_alias' => 'selector-' . self::$tag,
                'acl_res_activate' => '1',
            ]);
            $aclResourceId = (int) $connection->lastInsertId();
            $connection->insert('acl_res_group_relations', ['acl_res_id' => $aclResourceId, 'acl_group_id' => $accessGroupId]);
            $connection->insert('acl_resources_hg_relations', ['acl_res_id' => $aclResourceId, 'hg_hg_id' => $hostGroupIds['granted']]);

            $connection->commit();
        } catch (\Throwable $exception) {
            $connection->rollBack();

            throw $exception;
        } finally {
            $connection->close();
        }
    }

    public static function tearDownAfterClass(): void
    {
        $connection = self::setupConnection();
        $connection->beginTransaction();

        try {
            $realTimeDatabase = self::realTimeDatabase($connection);
            $connection->executeStatement("DELETE FROM {$realTimeDatabase}.hostgroups WHERE name LIKE ?", ['selector-%-' . self::$tag]);
            $connection->executeStatement(
                'DELETE FROM acl_resources_hg_relations WHERE acl_res_id IN (SELECT acl_res_id FROM acl_resources WHERE acl_res_name = ?)',
                ['selector-' . self::$tag],
            );
            $connection->executeStatement(
                'DELETE FROM acl_res_group_relations WHERE acl_res_id IN (SELECT acl_res_id FROM acl_resources WHERE acl_res_name = ?)',
                ['selector-' . self::$tag],
            );
            $connection->delete('acl_resources', ['acl_res_name' => 'selector-' . self::$tag]);
            $connection->executeStatement(
                'DELETE FROM acl_group_contacts_relations WHERE acl_group_id IN (SELECT acl_group_id FROM acl_groups WHERE acl_group_name = ?)',
                ['selector-' . self::$tag],
            );
            $connection->delete('acl_groups', ['acl_group_name' => 'selector-' . self::$tag]);
            $connection->executeStatement(
                'DELETE FROM security_authentication_tokens WHERE user_id IN (SELECT contact_id FROM contact WHERE contact_alias = ?)',
                [self::viewer()],
            );
            $connection->executeStatement(
                'DELETE FROM contact_password WHERE contact_id IN (SELECT contact_id FROM contact WHERE contact_alias = ?)',
                [self::viewer()],
            );
            $connection->delete('contact', ['contact_alias' => self::viewer()]);
            $connection->executeStatement('DELETE FROM hostgroup WHERE hg_name LIKE ?', ['selector-%-' . self::$tag]);
            $connection->commit();
        } catch (\Throwable $exception) {
            $connection->rollBack();

            throw $exception;
        } finally {
            $connection->close();
        }

        parent::tearDownAfterClass();
    }

    public function testARestrictedUserIsOfferedTheHostGroupsItsAclGrantsOnly(): void
    {
        $token = $this->loginWithPassword();

        $response = $this->request('GET', '/api/latest/monitoring/hostgroups', [
            'headers' => ['X-AUTH-TOKEN' => $token],
            'query' => ['limit' => '100', 'search' => json_encode(['name' => ['$rg' => self::$tag]], flags: JSON_THROW_ON_ERROR)],
        ]);

        self::assertResponseIsSuccessful();
        /** @var array{result: list<array{id: int, name: string}>} $body */
        $body = $response->toArray();
        self::assertSame([self::$hostGroupIds['granted']], array_column($body['result'], 'id'));
    }

    private static function viewer(): string
    {
        return 'selector-viewer-' . self::$tag;
    }

    private function loginWithPassword(): string
    {
        $response = $this->request('POST', '/api/latest/login', [
            'json' => ['security' => ['credentials' => ['login' => self::viewer(), 'password' => self::PASSWORD]]],
        ]);
        self::assertSame(200, $response->getStatusCode(), $response->getContent(false));

        /** @var array{security: array{token: string}} $body */
        $body = $response->toArray();

        return $body['security']['token'];
    }

    /**
     * A host group of the configuration, and as the broker stores it in the real-time database.
     */
    private static function insertHostGroup(Connection $connection, string $name): int
    {
        $connection->insert('hostgroup', ['hg_name' => "selector-{$name}-" . self::$tag]);
        $hostGroupId = (int) $connection->lastInsertId();
        $connection->executeStatement(
            'INSERT INTO ' . self::realTimeDatabase($connection) . '.hostgroups (hostgroup_id, name) VALUES (?, ?)',
            [$hostGroupId, "selector-{$name}-" . self::$tag],
        );

        return $hostGroupId;
    }

    private static function setupConnection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.test_setup_default_connection');
        Assert::isInstanceOf($connection, Connection::class);

        return $connection;
    }

    /**
     * The real-time database, quoted, for the legacy tables the setup connection writes there.
     */
    private static function realTimeDatabase(Connection $connection): string
    {
        $realTimeConnection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        Assert::isInstanceOf($realTimeConnection, Connection::class);

        return $connection->quoteSingleIdentifier($realTimeConnection->getDatabase() ?? 'centreon_storage');
    }
}
