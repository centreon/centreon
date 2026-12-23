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

namespace Tests\App\Security\Infrastructure\ApiPlatform\State\AccessGroup;

use PHPUnit\Framework\Attributes\DataProvider;
use Webmozart\Assert\Assert;

final class ListAccessGroupsProviderTest extends AccessGroupApiTestCase
{
    public function testItListsTheGroupsWithTheirCounts(): void
    {
        $contactId = $this->insertContact('julia');
        $first = $this->insertGroup('beta', ['acl_group_alias' => "x{$this->tag}"]);
        $second = $this->insertGroup('alpha', ['acl_group_activate' => '0']);
        $this->insertGroup('cloud rule', ['cloud_specific' => 1]);
        $this->link('acl_group_contacts_relations', 'contact_contact_id', $contactId, $first);
        $this->link('acl_res_group_relations', 'acl_res_id', $this->insert('acl_resources', ['acl_res_name' => 'managed', 'locked' => 1]), $first);
        $this->insertIdentityProviderRule($first);
        $this->login();

        $members = $this->listNames(['search' => $this->tag]);
        self::assertSame(["alpha-{$this->tag}", "beta-{$this->tag}"], $members);
        self::assertSame(["beta-{$this->tag}", "alpha-{$this->tag}"], $this->listNames(['search' => $this->tag, 'sort' => ['name' => 'desc']]));
        self::assertSame(["alpha-{$this->tag}"], $this->listNames(['search' => $this->tag, 'activated' => 'false']));
        self::assertSame([], $this->listNames(['search' => "%{$this->tag}"]));
        self::assertSame(["beta-{$this->tag}"], $this->listNames(['search' => "x{$this->tag}"]));
        self::assertSame(["alpha-{$this->tag}", "beta-{$this->tag}"], $this->listNames(['search' => $this->tag, 'sort' => ['alias' => 'asc']]));
        self::assertSame(["beta-{$this->tag}", "alpha-{$this->tag}"], $this->listNames(['search' => $this->tag, 'sort' => ['activated' => 'desc']]));

        $body = $this->request('GET', self::URI, ['headers' => ['accept' => 'application/ld+json'], 'query' => ['search' => $this->tag, 'itemsPerPage' => 1, 'page' => 2]])->toArray();
        self::assertSame(2, $body['totalItems']);
        Assert::isArray($body['member']);
        Assert::isArray($body['member'][0]);
        self::assertSame(
            ['id' => $first, 'contacts_count' => 1, 'contact_groups_count' => 0, 'resource_accesses_count' => 0, 'identity_provider_rules_count' => 1],
            array_intersect_key($body['member'][0], array_flip(['id', 'contacts_count', 'contact_groups_count', 'resource_accesses_count', 'identity_provider_rules_count'])),
        );
        self::assertGreaterThan(0, $second);
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('GET', self::URI, ['headers' => self::JSON]);

        self::assertResponseStatusCodeSame(401);
    }

    /**
     * @return iterable<string, array{?int, int, int}>
     */
    public static function provideAccessRights(): iterable
    {
        yield 'no access to the page' => [null, 403, 403];

        yield 'read-only access' => [self::ACL_ACCESS_READ_ONLY, 200, 403];

        yield 'read-write access' => [self::ACL_ACCESS_READ_WRITE, 200, 204];
    }

    #[DataProvider('provideAccessRights')]
    public function testTheMenuAccessGrantsTheReadsAndTheWrites(?int $accessRight, int $readStatus, int $deleteStatus): void
    {
        $id = $this->insertGroup('ops');
        $this->loginAsPageUser($accessRight);

        foreach (['', "/{$id}"] as $path) {
            $this->request('GET', self::URI . $path, ['headers' => self::JSON]);
            self::assertResponseStatusCodeSame($readStatus);
        }
        foreach (['contacts', 'contact_groups', 'menu_accesses', 'action_accesses', 'resource_accesses'] as $selector) {
            $this->request('GET', self::URI . "/{$selector}", ['headers' => self::JSON]);
            self::assertResponseStatusCodeSame($deleteStatus === 403 ? 403 : 200, $selector);
        }

        if ($deleteStatus === 403) {
            $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => ['activated' => false]]);
            self::assertResponseStatusCodeSame(403);
            $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "n-{$this->tag}", 'alias' => 'n']]);
            self::assertResponseStatusCodeSame(403);
            $this->request('POST', self::URI . '/_duplicate', ['headers' => self::JSON, 'json' => ['ids' => [$id]]]);
            self::assertResponseStatusCodeSame(403);
        } else {
            $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => ['alias' => 'new']]);
            self::assertResponseStatusCodeSame(200);
            $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "n-{$this->tag}", 'alias' => 'n']]);
            self::assertResponseStatusCodeSame(201);
            $this->request('POST', self::URI . '/_duplicate', ['headers' => self::JSON, 'json' => ['ids' => [$id]]]);
            self::assertResponseStatusCodeSame(200);
        }
        $this->request('DELETE', self::URI . "/{$id}", ['headers' => self::JSON]);
        self::assertResponseStatusCodeSame($deleteStatus);
        self::assertSame($deleteStatus === 403 ? 1 : 0, $this->countRows('acl_groups', ['acl_group_id' => $id, 'acl_group_activate' => '1']));
    }

    #[DataProvider('provideWriteAccess')]
    public function testAnAdministratorIsToldApartToThoseWhoCanWriteOnly(int $accessRight, bool $isTold): void
    {
        $id = $this->insertGroup('ops');
        $this->link('acl_group_contacts_relations', 'contact_contact_id', $this->insertContact('boss', admin: true), $id);

        $this->loginAsPageUser($accessRight);
        $body = $this->request('GET', self::URI . "/{$id}", ['headers' => self::JSON])->toArray();

        Assert::isArray($body['contacts']);
        Assert::isArray($body['contacts'][0]);
        self::assertSame("boss-{$this->tag}", $body['contacts'][0]['name']);
        self::assertSame($isTold, array_key_exists('is_administrator', $body['contacts'][0]));
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function provideWriteAccess(): iterable
    {
        yield 'read-only access' => [self::ACL_ACCESS_READ_ONLY, false];

        yield 'read-write access' => [self::ACL_ACCESS_READ_WRITE, true];
    }

    public function testItReadsTheIncompleteRowsOfOlderVersions(): void
    {
        $this->insertGroup('no status');
        $this->connection->executeStatement('UPDATE acl_groups SET acl_group_activate = NULL WHERE acl_group_name = ?', ["no status-{$this->tag}"]);
        $this->insert('acl_groups', ['acl_group_name' => '', 'acl_group_alias' => "nameless-{$this->tag}"]);
        $this->login();

        self::assertSame(["no status-{$this->tag}"], $this->listNames(['search' => $this->tag]));
        self::assertSame(["no status-{$this->tag}"], $this->listNames(['search' => $this->tag, 'activated' => 'false']));
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return list<string>
     */
    private function listNames(array $query): array
    {
        /** @var list<array{name: string}> $members */
        $members = $this->request('GET', self::URI, ['headers' => self::JSON, 'query' => $query])->toArray();

        return array_column($members, 'name');
    }

    private function insertIdentityProviderRule(int $groupId): void
    {
        $providerId = $this->connection->fetchOne('SELECT MIN(id) FROM provider_configuration');
        Assert::integerish($providerId);
        $this->connection->insert('security_provider_access_group_relation', [
            'claim_value' => $this->tag,
            'access_group_id' => $groupId,
            'provider_configuration_id' => (int) $providerId,
            'priority' => 1,
        ]);
    }
}
