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

namespace Tests\App\Security\Infrastructure\ApiPlatform\State\Session;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\App\Security\Infrastructure\ApiPlatform\SessionsApiTestTrait;
use Tests\App\Shared\ApiTestCase;

/**
 * @phpstan-type MemberTypeAlias = array{
 *     user: array{id: int, name: string, is_admin: bool, is_cloud_admin: bool, is_enabled: bool},
 *     ip_address: ?string,
 *     last_request: ?string,
 *     position: ?array<string, string>,
 *     ldap: ?array<string, ?string>,
 *     actions: ?array<string, bool|string|null>,
 * }
 */
final class ListSessionsProviderTest extends ApiTestCase
{
    use SessionsApiTestTrait;

    // Administration > Parameters > Centreon UI, a legacy page
    private const LEGACY_PAGE = 50110;

    // Administration > ACL > Menus Access, the form that grants the menu access rights
    private const MENU_ACCESS_FORM = __DIR__ . '/../../../../../../../../www/include/options/accessLists/menusACL/formMenusAccess.ihtml';

    protected function setUp(): void
    {
        parent::setUp();

        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;
        $this->enableLdapAuthentication(true);
    }

    public function testItRefusesAnAnonymousRequest(): void
    {
        $this->requestAs(null, 'GET', self::ENDPOINT);

        self::assertResponseStatusCodeSame(401);
    }

    public function testItRefusesAUserWithoutTheSessionsPage(): void
    {
        $userId = $this->createContact('no-menu-user');

        $this->requestAs($this->createWebSession($userId), 'GET', self::ENDPOINT);

        self::assertResponseStatusCodeSame(403);
        self::assertJsonContains(['message' => 'You are not allowed to list the sessions']);
    }

    public function testItRefusesAnApiTokenEvenOfAnAdministrator(): void
    {
        $this->createApiUser($this->connection, 'token-admin', admin: true);
        $this->login('token-admin');

        $this->request('GET', self::ENDPOINT);

        self::assertResponseStatusCodeSame(403);
    }

    public function testItRefusesAnApiTokenSentWithASessionCookie(): void
    {
        $adminId = $this->createContact('cookie-and-token-admin', admin: true);
        $sessionId = $this->createWebSession($adminId);

        $this->requestAs($sessionId, 'GET', self::ENDPOINT, ['X-AUTH-TOKEN' => $this->createApiToken($adminId)]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testItListsEverySessionToAUserWithThePageInReadOnlyMode(): void
    {
        $readerId = $this->createContact('b-reader');
        $this->grantSessionsPage($readerId, self::ACL_ACCESS_READ_ONLY);
        $readerSession = $this->createWebSession($readerId, currentPage: self::LEGACY_PAGE, ipAddress: '192.0.2.10', lastReload: 1_700_000_100);
        $ldapId = $this->createContact('a-ldap-user', authType: 'ldap', ldapLastSync: 1_690_000_000);
        $this->createWebSession($ldapId, ipAddress: '192.0.2.20', lastReload: 1_700_000_200);
        $this->createWebSession($ldapId, ipAddress: '192.0.2.21', lastReload: null);
        // two users of the same name: the administrator after the other one
        $adminId = $this->createContact('c-namesake', admin: true);
        $namesakeId = $this->createContact('c-namesake');
        $this->createWebSession($adminId, ipAddress: '192.0.2.30');
        $this->createWebSession($namesakeId, ipAddress: '192.0.2.31');

        $members = $this->members($this->requestAs($readerSession, 'GET', self::ENDPOINT)->toArray());

        self::assertResponseIsSuccessful();
        // where the users are is withheld from anybody but an administrator
        self::assertSame(
            [
                [$ldapId, 'a-ldap-user', false, null, '2023-11-14T22:16:40+00:00'],
                [$ldapId, 'a-ldap-user', false, null, null],
                [$readerId, 'b-reader', false, null, '2023-11-14T22:15:00+00:00'],
                [$namesakeId, 'c-namesake', false, null, '2023-11-14T22:13:20+00:00'],
                [$adminId, 'c-namesake', true, null, '2023-11-14T22:13:20+00:00'],
            ],
            array_map(
                static fn (array $member): array => [
                    $member['user']['id'],
                    $member['user']['name'],
                    $member['user']['is_admin'],
                    $member['ip_address'],
                    $member['last_request'],
                ],
                $members,
            ),
        );
        foreach ($members as $member) {
            // no Cloud administrator on an on-premise platform
            self::assertFalse($member['user']['is_cloud_admin']);
            self::assertNull($member['position']);
            // the LDAP details go with the synchronization, which a read-only user cannot request
            self::assertNull($member['ldap']);
            // a read-only user takes no action
            self::assertNull($member['actions']);
        }
    }

    public function testItListsTheSessionsToAUserWithThePageInReadAndWriteModeWithTheirActions(): void
    {
        $editorId = $this->createContact('b-editor');
        $this->grantSessionsPage($editorId, self::ACL_ACCESS_READ_WRITE);
        $editorSession = $this->createWebSession($editorId);
        $ldapId = $this->createContact('a-ldap-user', authType: 'ldap', ldapLastSync: 1_690_000_000);
        $this->createWebSession($ldapId);
        $adminId = $this->createContact('c-admin', admin: true, authType: 'ldap');
        $this->createWebSession($adminId);

        $members = $this->membersByUser($this->requestAs($editorSession, 'GET', self::ENDPOINT)->toArray());

        self::assertResponseIsSuccessful();
        // the LDAP details go to whoever may request the synchronization
        self::assertSame(['@type' => 'SessionLdapOutput', 'last_synchronization' => '2023-07-22T04:26:40+00:00'], $members[$ldapId]['ldap']);
        self::assertSame(['@type' => 'SessionLdapOutput', 'last_synchronization' => null], $members[$adminId]['ldap']);
        self::assertNull($members[$editorId]['ldap']);
        // never on themselves, nor on an administrator, and the synchronization of an LDAP user only
        self::assertSame($this->actions(true, null, true, null), $members[$ldapId]['actions']);
        self::assertSame($this->actions(false, 'administrator_sessions', false, 'administrator_sessions'), $members[$adminId]['actions']);
        self::assertSame($this->actions(false, 'own_sessions', false, 'own_sessions'), $members[$editorId]['actions']);
        // where the users are stays an administrator's
        foreach ($members as $member) {
            self::assertNull($member['ip_address']);
            self::assertNull($member['position']);
        }
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideMenuAccessFormChoices(): iterable
    {
        yield 'Read Only' => ['label_readonly', false];

        yield 'Read/Write' => ['label_readwrite', true];
    }

    /**
     * A menu access right saved as its form saves it: updateLCARelation() stores the value of the option chosen.
     */
    #[DataProvider('provideMenuAccessFormChoices')]
    public function testTheMenuAccessFormGrantsTheActionsWithReadWriteOnly(string $choice, bool $grantsActions): void
    {
        $viewerId = $this->createContact('form-granted-user');
        $this->grantSessionsPage($viewerId, $this->menuAccessFormValue($choice));
        $userId = $this->createContact('acted-on-user', authType: 'ldap');
        $this->createWebSession($userId);

        $members = $this->membersByUser($this->requestAs($this->createWebSession($viewerId), 'GET', self::ENDPOINT)->toArray());

        self::assertResponseIsSuccessful();
        if ($grantsActions) {
            self::assertNotNull($members[$userId]['actions']);
            self::assertTrue($members[$userId]['actions']['log_out']);
            self::assertTrue($members[$userId]['actions']['request_ldap_synchronization']);
        } else {
            self::assertNull($members[$userId]['actions']);
        }
    }

    public function testItListsTheSessionsOfADisabledUser(): void
    {
        $adminId = $this->createContact('disabling-admin', admin: true);
        $adminSession = $this->createWebSession($adminId);
        $disabledId = $this->createContact('disabled-user', enabled: false);
        $this->createWebSession($disabledId);

        $members = $this->membersByUser($this->requestAs($adminSession, 'GET', self::ENDPOINT)->toArray());

        self::assertResponseIsSuccessful();
        self::assertFalse($members[$disabledId]['user']['is_enabled']);
        self::assertTrue($members[$adminId]['user']['is_enabled']);
    }

    public function testItGivesAnAdministratorTheAddressAndThePosition(): void
    {
        $adminId = $this->createContact('locating-admin', admin: true);
        $adminSession = $this->createWebSession($adminId, currentPage: self::LEGACY_PAGE, ipAddress: '192.0.2.40');

        $members = $this->membersByUser($this->requestAs($adminSession, 'GET', self::ENDPOINT)->toArray());

        self::assertResponseIsSuccessful();
        self::assertSame('192.0.2.40', $members[$adminId]['ip_address']);
        self::assertNotNull($members[$adminId]['position']);
    }

    public function testItTellsAnAdministratorTheActionsOnEveryUserButThemselves(): void
    {
        $adminId = $this->createContact('acting-admin', admin: true);
        $adminSession = $this->createWebSession($adminId);
        $userId = $this->createContact('acted-on-user', authType: 'ldap');
        $this->createWebSession($userId);

        $members = $this->membersByUser($this->requestAs($adminSession, 'GET', self::ENDPOINT)->toArray());

        self::assertResponseIsSuccessful();
        self::assertSame($this->actions(false, 'own_sessions', false, 'own_sessions'), $members[$adminId]['actions']);
        self::assertSame($this->actions(true, null, true, null), $members[$userId]['actions']);
    }

    public function testItTellsTheLdapSynchronizationOfAUserWhoDoesNotLogInThroughLdapRefused(): void
    {
        $adminSession = $this->createWebSession($this->createContact('acting-admin', admin: true));
        $localId = $this->createContact('local-user');
        $this->createWebSession($localId);

        $members = $this->membersByUser($this->requestAs($adminSession, 'GET', self::ENDPOINT)->toArray());

        self::assertResponseIsSuccessful();
        self::assertSame($this->actions(true, null, false, 'not_an_ldap_user'), $members[$localId]['actions']);
    }

    public function testItTellsTheLdapSynchronizationRefusedWhileLdapAuthenticationIsDisabled(): void
    {
        $this->enableLdapAuthentication(false);
        $editorId = $this->createContact('b-editor');
        $this->grantSessionsPage($editorId, self::ACL_ACCESS_READ_WRITE);
        $ldapId = $this->createContact('a-ldap-user', authType: 'ldap', ldapLastSync: 1_690_000_000);
        $this->createWebSession($ldapId);
        $adminId = $this->createContact('c-admin', admin: true, authType: 'ldap');
        $this->createWebSession($adminId);

        $members = $this->membersByUser($this->requestAs($this->createWebSession($editorId), 'GET', self::ENDPOINT)->toArray());

        self::assertResponseIsSuccessful();
        // the user is still told an LDAP user, whose synchronization waits for LDAP authentication
        self::assertNotNull($members[$ldapId]['ldap']);
        self::assertSame($this->actions(true, null, false, 'ldap_authentication_disabled'), $members[$ldapId]['actions']);
        // a refusal about the user stays the reason told
        self::assertSame($this->actions(false, 'administrator_sessions', false, 'administrator_sessions'), $members[$adminId]['actions']);
    }

    public function testItGivesAnAdministratorTheLdapDetails(): void
    {
        $adminId = $this->createContact('ldap-admin', admin: true);
        $adminSession = $this->createWebSession($adminId);
        $syncedId = $this->createContact('ldap-synced', authType: 'ldap', ldapLastSync: 1_690_000_000);
        $neverSyncedId = $this->createContact('ldap-never-synced', authType: 'ldap');
        $this->createWebSession($syncedId);
        $this->createWebSession($neverSyncedId);

        $members = $this->membersByUser($this->requestAs($adminSession, 'GET', self::ENDPOINT)->toArray());

        self::assertResponseIsSuccessful();
        self::assertNull($members[$adminId]['ldap']);
        self::assertSame(['@type' => 'SessionLdapOutput', 'last_synchronization' => '2023-07-22T04:26:40+00:00'], $members[$syncedId]['ldap']);
        self::assertSame(['@type' => 'SessionLdapOutput', 'last_synchronization' => null], $members[$neverSyncedId]['ldap']);
    }

    public function testItLinksThePositionToItsPage(): void
    {
        $adminId = $this->createContact('position-admin', admin: true);
        $adminSession = $this->createWebSession($adminId, currentPage: self::LEGACY_PAGE);
        $reactPage = $this->connection->fetchAssociative(
            "SELECT topology_page, topology_name, topology_url FROM topology WHERE is_react = '1' AND topology_page IS NOT NULL ORDER BY topology_page LIMIT 1",
        );
        self::assertIsArray($reactPage, 'no React page in the fixtures');
        $reactUserId = $this->createContact('react-page-user');
        self::assertIsNumeric($reactPage['topology_page']);
        $this->createWebSession($reactUserId, currentPage: (int) $reactPage['topology_page']);
        $optionsUserId = $this->createContact('options-page-user');
        $this->connection->update('topology', ['topology_url_opt' => '&o=c'], ['topology_page' => self::LEGACY_PAGE + 1]);
        $this->createWebSession($optionsUserId, currentPage: self::LEGACY_PAGE + 1);
        $lostUserId = $this->createContact('lost-user');
        $this->createWebSession($lostUserId, currentPage: 99_999);
        $legacyPage = $this->connection->fetchAssociative('SELECT topology_name, topology_url_opt FROM topology WHERE topology_page = :page', ['page' => self::LEGACY_PAGE]);
        self::assertIsArray($legacyPage, 'the legacy page is missing from the fixtures');
        self::assertIsString($legacyPage['topology_url_opt']);
        $optionsName = $this->connection->fetchOne('SELECT topology_name FROM topology WHERE topology_page = :page', ['page' => self::LEGACY_PAGE + 1]);

        $members = $this->membersByUser($this->requestAs($adminSession, 'GET', self::ENDPOINT)->toArray());

        self::assertResponseIsSuccessful();
        // the legacy page opens with its URL options, as from the menu
        self::assertSame(
            ['@type' => 'SessionPositionOutput', 'name' => $legacyPage['topology_name'], 'url' => '/main.php?p=' . self::LEGACY_PAGE . $legacyPage['topology_url_opt']],
            $members[$adminId]['position'],
        );
        self::assertSame(['@type' => 'SessionPositionOutput', 'name' => $optionsName, 'url' => '/main.php?p=' . (self::LEGACY_PAGE + 1) . '&o=c'], $members[$optionsUserId]['position']);
        self::assertSame(['@type' => 'SessionPositionOutput', 'name' => $reactPage['topology_name'], 'url' => $reactPage['topology_url']], $members[$reactUserId]['position']);
        self::assertNull($members[$lostUserId]['position']);
    }

    public function testItServesNoSingleSession(): void
    {
        $adminSession = $this->createWebSession($this->createContact('curious-admin', admin: true));
        $sessionRowId = $this->fetchInt('SELECT id FROM session WHERE session_id = :id', ['id' => $adminSession]);

        $this->requestAs($adminSession, 'GET', self::ENDPOINT . "/{$sessionRowId}");

        self::assertResponseStatusCodeSame(404);
    }

    public function testItNeverSendsASessionIdOrAToken(): void
    {
        $adminId = $this->createContact('secret-admin', admin: true);
        $sessionId = $this->createWebSession($adminId, withRefreshToken: true);
        $apiToken = $this->createApiToken($adminId);

        $body = $this->requestAs($sessionId, 'GET', self::ENDPOINT)->getContent();

        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString($sessionId, $body);
        self::assertStringNotContainsString($apiToken, $body);
        self::assertStringNotContainsString('session_id', $body);
        self::assertStringNotContainsString('token', $body);
    }

    /**
     * @return array<string, bool|string|null> the actions the listing tells, in the order it tells them
     */
    private function actions(bool $logOut, ?string $logOutRefusal, bool $requestLdapSynchronization, ?string $requestLdapSynchronizationRefusal): array
    {
        return [
            '@type' => 'SessionActionsOutput',
            'log_out' => $logOut,
            'log_out_refusal' => $logOutRefusal,
            'request_ldap_synchronization' => $requestLdapSynchronization,
            'request_ldap_synchronization_refusal' => $requestLdapSynchronizationRefusal,
        ];
    }

    /**
     * The value the menu access form posts for an option of a page that offers the read-only access: the radio button
     * after the option's label.
     */
    private function menuAccessFormValue(string $choice): int
    {
        $form = file_get_contents(self::MENU_ACCESS_FORM);
        self::assertIsString($form);
        self::assertSame(
            1,
            preg_match('/\{\$' . preg_quote($choice, '/') . '\}\s*<input[^>]*type="radio"[^>]*value="(\d+)"/', $form, $matches),
            "the menu access form has no {$choice} option",
        );

        return (int) $matches[1];
    }

    /**
     * @param array<array-key, mixed> $body
     *
     * @return list<MemberTypeAlias>
     */
    private function members(array $body): array
    {
        $members = $body['member'] ?? null;
        self::assertIsArray($members, 'the listing has no member');

        /** @var list<MemberTypeAlias> $members */
        return $members;
    }

    /**
     * @param array<array-key, mixed> $body
     *
     * @return array<int, MemberTypeAlias>
     */
    private function membersByUser(array $body): array
    {
        $byUser = [];
        foreach ($this->members($body) as $member) {
            $byUser[$member['user']['id']] = $member;
        }

        return $byUser;
    }
}
