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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\HostCategory;

use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\GrantsHostCategoryTopologyRole;
use Tests\App\Shared\ApiTestCase;
use Webmozart\Assert\Assert;

final class CreateHostCategoryProcessorTest extends ApiTestCase
{
    use GrantsHostCategoryTopologyRole;
    private const URI = '/api/configuration/host_categories';
    private const JSON = ['accept' => 'application/json'];

    private Connection $connection;

    private Connection $realTimeConnection;

    private string $tag;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        /** @var Connection $realTimeConnection */
        $realTimeConnection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $this->realTimeConnection = $realTimeConnection;

        $this->tag = Uuid::v4()->toRfc4122();
    }

    public function testItCreatesTheCategoryAndAnswersItsDetailAsGetDoes(): void
    {
        $hostId = $this->insertHost("srv-{$this->tag}");
        $templateId = $this->insertHost("tpl-{$this->tag}", register: '0');
        $this->login();

        $body = $this->create([
            'name' => "  linux servers {$this->tag}\\",
            'alias' => ' Linux servers\\ ',
            'comment' => 'Every distribution',
            'activated' => false,
            'host_ids' => [$hostId, $hostId],
            'host_template_ids' => [$templateId, $templateId],
        ]);

        $id = $this->idOf($body);
        $expected = [
            'id' => $id,
            'name' => "linux_servers_{$this->tag}",
            'alias' => 'Linux servers\\',
            'comment' => 'Every distribution',
            'activated' => false,
            'enabled_hosts_count' => 1,
            'disabled_hosts_count' => 0,
            'hosts' => [['id' => $hostId, 'name' => "srv-{$this->tag}"]],
            'host_templates' => [['id' => $templateId, 'name' => "tpl-{$this->tag}"]],
        ];
        $this->assertSameKeysAndValues($expected, $body);
        $this->assertSameKeysAndValues($expected, $this->request('GET', self::URI . '/' . $id, ['headers' => self::JSON])->toArray());
        self::assertSame(2, $this->intValue('SELECT COUNT(*) FROM hostcategories_relation WHERE hostcategories_hc_id = ?', [$id]));
        self::assertNull($this->connection->fetchOne('SELECT level FROM hostcategories WHERE hc_id = ?', [$id]));
        $this->assertLoggedCreation($id, "linux_servers_{$this->tag}", [
            'hc_alias' => 'Linux servers\\',
            'hc_activate' => '0',
            'hc_hosts' => (string) $hostId,
            'hc_hostsTemplate' => (string) $templateId,
        ]);
    }

    public function testTheUnsetValuesAreStoredNull(): void
    {
        $this->login();

        $body = $this->create(['name' => "bare-{$this->tag}", 'alias' => 'Bare', 'comment' => '']);

        self::assertNull($body['comment'] ?? null);
        self::assertTrue($body['activated']);
        $read = $this->request('GET', self::URI . '/' . $this->idOf($body), ['headers' => self::JSON])->toArray();
        self::assertNull($read['comment'] ?? null);
        self::assertTrue($read['activated']);
        self::assertSame(
            ['hc_comment' => null, 'hc_activate' => '1'],
            $this->connection->fetchAssociative('SELECT hc_comment, hc_activate FROM hostcategories WHERE hc_id = ?', [$this->idOf($body)]),
        );
    }

    public function testItRequiresAuthentication(): void
    {
        $this->post(['name' => "cat-{$this->tag}", 'alias' => 'cat']);

        self::assertResponseStatusCodeSame(401);
    }

    public function testAReaderOfTheHostCategoriesPageIsForbidden(): void
    {
        $this->loginAsHostCategoryReader($this->connection, $this->tag);

        $response = $this->post(['name' => "cat-{$this->tag}", 'alias' => 'cat']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to create host categories', $response->toArray(false)['message']);
        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM hostcategories WHERE hc_name = ?', ["cat-{$this->tag}"]));
    }

    public function testANameTakenOnceNormalizedByACategoryOrASeverityIsRefusedOnItsField(): void
    {
        $this->insertHostCategory("Linux_{$this->tag}");
        $this->insertHostCategory("Critical_{$this->tag}", level: 1);
        $this->login();

        $response = $this->post(['name' => " linux {$this->tag}", 'alias' => 'Linux']);
        self::assertResponseStatusCodeSame(422);
        $this->assertRefusedOn('name', $response);

        $response = $this->post(['name' => "critical_{$this->tag}", 'alias' => 'Critical']);
        self::assertResponseStatusCodeSame(422);
        $this->assertRefusedOn('name', $response);
    }

    public function testAMissingOrBlankNameOrAliasIsRefused(): void
    {
        $this->login();

        $response = $this->post(['alias' => 'cat']);
        self::assertResponseStatusCodeSame(422);
        $this->assertRefusedOn('name', $response);

        $response = $this->post(['name' => "cat-{$this->tag}", 'alias' => ' \\']);
        self::assertResponseStatusCodeSame(422);
        $this->assertRefusedOn('alias', $response);
    }

    public function testAnUnknownHostTemplateOrAHostTemplateGivenAsAHostIsRefusedOnItsField(): void
    {
        $templateId = $this->insertHost("tpl-{$this->tag}", register: '0');
        $this->login();

        $response = $this->post(['name' => "cat-{$this->tag}", 'alias' => 'cat', 'host_ids' => [$templateId]]);
        self::assertResponseStatusCodeSame(422);
        $this->assertRefusedOn('host_ids', $response);

        $response = $this->post(['name' => "cat-{$this->tag}", 'alias' => 'cat', 'host_template_ids' => [2147483647]]);
        self::assertResponseStatusCodeSame(422);
        $this->assertRefusedOn('host_template_ids', $response);
    }

    public function testANonAdminEditorLinksOnlyTheHostsTheyCanSeeAndFlagsTheirAccessGroup(): void
    {
        $visibleHostId = $this->insertHost("in-{$this->tag}");
        $hiddenHostId = $this->insertHost("out-{$this->tag}");
        $user = $this->loginAsHostCategoryEditor($this->connection, $this->tag);
        $this->grantHosts($this->realTimeConnection, $user['accessGroupId'], [$visibleHostId]);
        $this->connection->update('acl_groups', ['acl_group_changed' => '0'], ['acl_group_id' => $user['accessGroupId']]);

        $response = $this->post(['name' => "cat-{$this->tag}", 'alias' => 'cat', 'host_ids' => [$visibleHostId, $hiddenHostId]]);
        self::assertResponseStatusCodeSame(422);
        $this->assertRefusedOn('host_ids', $response);
        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM hostcategories WHERE hc_name = ?', ["cat-{$this->tag}"]));
        self::assertSame(0, $this->intValue('SELECT acl_group_changed FROM acl_groups WHERE acl_group_id = ?', [$user['accessGroupId']]));

        $body = $this->create(['name' => "cat-{$this->tag}", 'alias' => 'cat', 'host_ids' => [$visibleHostId]]);

        self::assertSame([['id' => $visibleHostId, 'name' => "in-{$this->tag}"]], $body['hosts']);
        self::assertSame(1, $this->intValue('SELECT acl_group_changed FROM acl_groups WHERE acl_group_id = ?', [$user['accessGroupId']]));
        self::assertSame(0, $this->intValue('SELECT COUNT(*) FROM acl_resources_hc_relations WHERE hc_id = ?', [$this->idOf($body)]));
    }

    /**
     * @param array<string, mixed> $body
     */
    private function post(array $body): ResponseInterface
    {
        return $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => $body]);
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private function create(array $body): array
    {
        $response = $this->post($body);
        self::assertResponseStatusCodeSame(201, $response->getContent(false));
        $created = $response->toArray();
        Assert::isMap($created);
        self::assertSame(self::URI . '/' . $this->idOf($created), $response->getHeaders()['location'][0] ?? null);

        return $created;
    }

    /**
     * @param array<string, mixed> $body
     */
    private function idOf(array $body): int
    {
        Assert::integer($body['id'] ?? null);

        return $body['id'];
    }

    /**
     * @param list<int|string> $parameters
     */
    private function intValue(string $sql, array $parameters): int
    {
        $value = $this->connection->fetchOne($sql, $parameters);
        Assert::integerish($value);

        return (int) $value;
    }

    /**
     * @param array<string, string> $someDetails
     */
    private function assertLoggedCreation(int $id, string $name, array $someDetails): void
    {
        self::assertSame(
            [['action_type' => 'a', 'object_name' => $name]],
            $this->realTimeConnection->fetchAllAssociative(
                "SELECT action_type, object_name FROM log_action WHERE object_type = 'hostcategories' AND object_id = ?",
                [$id],
            ),
        );
        $details = $this->realTimeConnection->fetchAllKeyValue(
            "SELECT lam.field_name, lam.field_value
             FROM log_action_modification lam
             INNER JOIN log_action la ON la.action_log_id = lam.action_log_id
             WHERE la.object_type = 'hostcategories' AND la.object_id = ?",
            [$id],
        );
        self::assertSame($name, $details['hc_name'] ?? null);
        foreach ($someDetails as $field => $value) {
            self::assertSame($value, $details[$field] ?? null, $field);
        }
    }

    private function assertRefusedOn(string $field, ResponseInterface $response): void
    {
        $message = $response->toArray(false)['message'] ?? null;
        self::assertIsString($message);
        self::assertStringContainsString("[{$field}]", $message);
    }

    /**
     * The order of the keys is not part of the contract.
     *
     * @param array<string, mixed> $expected
     * @param array<array-key, mixed> $actual
     */
    private function assertSameKeysAndValues(array $expected, array $actual): void
    {
        ksort($expected);
        ksort($actual);

        self::assertSame($expected, $actual);
    }

    private function insertHostCategory(string $name, ?int $level = null): int
    {
        $this->connection->insert('hostcategories', ['hc_name' => $name, 'hc_alias' => $name, 'hc_activate' => '1', 'level' => $level]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param '0'|'1' $register
     */
    private function insertHost(string $name, string $register = '1'): int
    {
        $this->connection->insert('host', ['host_name' => $name, 'host_register' => $register, 'host_activate' => '1']);

        return (int) $this->connection->lastInsertId();
    }
}
