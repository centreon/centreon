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

namespace Tests\App\Security\Infrastructure;

use Doctrine\DBAL\Connection;

/**
 * Users, and their web sessions as the login stores them: a `session` row whose id is also the token of a
 * `security_authentication_tokens` row, backed by a `security_token` row.
 *
 * Requires the using class to extend PHPUnit\Framework\TestCase and to set `$this->connection`.
 */
trait WebSessionFixtures
{
    // the local provider, see www/install/insertBaseConf.sql
    private const LOCAL_PROVIDER_CONFIGURATION_ID = 1;

    private Connection $connection;

    private function createContact(
        string $name,
        bool $admin = false,
        string $authType = 'local',
        int $ldapLastSync = 0,
        bool $enabled = true,
    ): int {
        $this->connection->insert('contact', [
            'contact_name' => $name,
            'contact_alias' => $name,
            'contact_admin' => $admin ? '1' : '0',
            'contact_auth_type' => $authType,
            'contact_ldap_last_sync' => $ldapLastSync,
            'contact_register' => '1',
            'contact_activate' => $enabled ? '1' : '0',
            'contact_email' => "{$name}@example.com",
        ]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * Makes the user a Cloud administrator, as a Cloud platform does: a member of the customer administrators' access
     * group, directly or through a contact group.
     */
    private function makeCloudAdmin(int $contactId, bool $throughContactGroup = false, bool $isGroupEnabled = true): void
    {
        $this->connection->insert('acl_groups', [
            'acl_group_name' => 'customer_admin_acl',
            'acl_group_alias' => 'customer_admin_acl',
            'acl_group_activate' => $isGroupEnabled ? '1' : '0',
        ]);
        $aclGroupId = (int) $this->connection->lastInsertId();
        if (! $throughContactGroup) {
            $this->connection->insert('acl_group_contacts_relations', ['acl_group_id' => $aclGroupId, 'contact_contact_id' => $contactId]);

            return;
        }

        $this->connection->insert('contactgroup', ['cg_name' => "admins-of-{$contactId}", 'cg_alias' => "admins-of-{$contactId}", 'cg_activate' => '1']);
        $contactGroupId = (int) $this->connection->lastInsertId();
        $this->connection->insert('contactgroup_contact_relation', ['contactgroup_cg_id' => $contactGroupId, 'contact_contact_id' => $contactId]);
        $this->connection->insert('acl_group_contactgroups_relations', ['acl_group_id' => $aclGroupId, 'cg_cg_id' => $contactGroupId]);
    }

    /**
     * @return string the session id, which the browser sends as its session cookie
     */
    private function createWebSession(
        int $contactId,
        ?int $currentPage = null,
        string $ipAddress = '192.0.2.1',
        ?int $lastReload = 1_700_000_000,
        bool $withRefreshToken = false,
    ): string {
        $sessionId = bin2hex(random_bytes(16));
        $providerTokenId = $this->createSecurityToken($sessionId);
        $refreshTokenId = $withRefreshToken ? $this->createSecurityToken(bin2hex(random_bytes(16))) : null;
        $this->connection->insert('security_authentication_tokens', [
            'token' => $sessionId,
            'provider_token_id' => $providerTokenId,
            'provider_token_refresh_id' => $refreshTokenId,
            'provider_configuration_id' => self::LOCAL_PROVIDER_CONFIGURATION_ID,
            'user_id' => $contactId,
            'token_type' => 'auto',
            'is_revoked' => 0,
        ]);
        $this->connection->insert('session', [
            'session_id' => $sessionId,
            'user_id' => $contactId,
            'current_page' => $currentPage,
            'last_reload' => $lastReload,
            'ip_address' => $ipAddress,
        ]);

        return $sessionId;
    }

    /**
     * @return string an API token of the user, as Administration > API tokens creates it
     */
    private function createApiToken(int $contactId): string
    {
        $token = bin2hex(random_bytes(16));
        $this->connection->insert('security_authentication_tokens', [
            'token' => $token,
            'provider_token_id' => $this->createSecurityToken($token),
            'provider_configuration_id' => self::LOCAL_PROVIDER_CONFIGURATION_ID,
            'user_id' => $contactId,
            'token_name' => "token-{$token}",
            'token_type' => 'manual',
            'is_revoked' => 0,
        ]);

        return $token;
    }

    private function sessionCount(int $contactId): int
    {
        return $this->fetchInt('SELECT COUNT(*) FROM session WHERE user_id = :id', ['id' => $contactId]);
    }

    private function unknownContactId(): int
    {
        return $this->fetchInt('SELECT MAX(contact_id) + 1000 FROM contact');
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function fetchInt(string $query, array $parameters = []): int
    {
        $value = $this->connection->fetchOne($query, $parameters);
        self::assertIsNumeric($value, "no number from: {$query}");

        return (int) $value;
    }

    private function isAuthenticationToken(string $token): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM security_authentication_tokens WHERE token = :token', ['token' => $token]) !== false;
    }

    private function isSecurityToken(string $token): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM security_token WHERE token = :token', ['token' => $token]) !== false;
    }

    private function createSecurityToken(string $token): int
    {
        $this->connection->insert('security_token', [
            'token' => $token,
            'creation_date' => 1_700_000_000,
            // a session in use: SessionAuthenticator refreshes an expired one through its provider
            'expiration_date' => 4_102_444_800,
        ]);

        return (int) $this->connection->lastInsertId();
    }
}
