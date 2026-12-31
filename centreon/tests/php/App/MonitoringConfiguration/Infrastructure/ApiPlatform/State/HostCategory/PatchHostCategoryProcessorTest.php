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

final class PatchHostCategoryProcessorTest extends ApiTestCase
{
    use GrantsHostCategoryTopologyRole;
    private const URI = '/api/configuration/host_categories';
    private const JSON = ['accept' => 'application/json'];
    private const PATCH_HEADERS = ['accept' => 'application/json', 'Content-Type' => 'application/merge-patch+json'];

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

    public function testItUpdatesTheCategoryAsGetThenShowsItAndLogsTheChange(): void
    {
        $droppedHostId = $this->insertHost("dropped-{$this->tag}");
        $newHostId = $this->insertHost("new-{$this->tag}");
        $keptTemplateId = $this->insertHost("tpl-{$this->tag}", register: '0');
        $newTemplateId = $this->insertHost("new-tpl-{$this->tag}", register: '0');
        $id = $this->insertHostCategory("before-{$this->tag}", comment: 'A comment');
        $this->link($id, $droppedHostId, $keptTemplateId);
        $this->login();

        $this->patch($id, [
            'name' => " windows servers {$this->tag}\\",
            'alias' => 'Windows servers\\ ',
            'comment' => null,
            'activated' => false,
            'host_ids' => [$newHostId, $newHostId],
            'host_template_ids_to_add' => [$newTemplateId],
        ]);

        self::assertResponseStatusCodeSame(204);
        $this->assertSameKeysAndValues([
            'id' => $id,
            'name' => "windows_servers_{$this->tag}",
            'alias' => 'Windows servers\\',
            'activated' => false,
            'enabled_hosts_count' => 1,
            'disabled_hosts_count' => 0,
            'hosts' => [['id' => $newHostId, 'name' => "new-{$this->tag}"]],
            'host_templates' => [
                ['id' => $newTemplateId, 'name' => "new-tpl-{$this->tag}"],
                ['id' => $keptTemplateId, 'name' => "tpl-{$this->tag}"],
            ],
        ], $this->get($id));
        self::assertSame(3, $this->intValue('SELECT COUNT(*) FROM hostcategories_relation WHERE hostcategories_hc_id = ?', [$id]));
        self::assertSame([['action_type' => 'c', 'object_name' => "windows_servers_{$this->tag}"]], $this->loggedActions($id));
        $details = $this->loggedDetails($id);
        self::assertSame('Windows servers\\', $details['hc_alias'] ?? null);
        self::assertSame('0', $details['hc_activate'] ?? null);
        self::assertSame((string) $newHostId, $details['hc_hosts'] ?? null);
    }

    public function testAKeyLeftOutKeepsItsValueAndAnEmptyCommentUnsetsIt(): void
    {
        $hostId = $this->insertHost("host-{$this->tag}");
        $templateId = $this->insertHost("tpl-{$this->tag}", register: '0');
        $id = $this->insertHostCategory("kept-{$this->tag}", comment: 'Kept');
        $this->link($id, $hostId, $templateId);
        $this->login();

        $this->patch($id, ['activated' => false]);
        self::assertResponseStatusCodeSame(204);
        $category = $this->get($id);
        self::assertSame('Kept', $category['comment']);
        self::assertSame([['id' => $hostId, 'name' => "host-{$this->tag}"]], $category['hosts']);
        self::assertSame([['id' => $templateId, 'name' => "tpl-{$this->tag}"]], $category['host_templates']);

        $this->patch($id, ['comment' => 'Changed']);
        self::assertSame('Changed', $this->get($id)['comment']);

        $this->patch($id, ['comment' => '']);
        self::assertResponseStatusCodeSame(204);
        self::assertArrayNotHasKey('comment', $this->get($id));
    }

    public function testTheHostsCanBeRemovedAndTheHostTemplatesReplaced(): void
    {
        $removedHostId = $this->insertHost("removed-{$this->tag}");
        $keptHostId = $this->insertHost("kept-{$this->tag}");
        $oldTemplateId = $this->insertHost("old-tpl-{$this->tag}", register: '0');
        $newTemplateId = $this->insertHost("new-tpl-{$this->tag}", register: '0');
        $id = $this->insertHostCategory("cat-{$this->tag}");
        $this->link($id, $removedHostId, $keptHostId, $oldTemplateId);
        $this->login();

        $this->patch($id, ['host_ids_to_remove' => [$removedHostId], 'host_template_ids' => [$newTemplateId]]);

        self::assertResponseStatusCodeSame(204);
        $category = $this->get($id);
        self::assertSame([['id' => $keptHostId, 'name' => "kept-{$this->tag}"]], $category['hosts']);
        self::assertSame([['id' => $newTemplateId, 'name' => "new-tpl-{$this->tag}"]], $category['host_templates']);
    }

    public function testDisablingThenEnablingLogsTheBareActions(): void
    {
        $id = $this->insertHostCategory("status-{$this->tag}");
        $this->login();

        $this->patch($id, ['activated' => false]);
        self::assertResponseStatusCodeSame(204);
        self::assertFalse($this->get($id)['activated']);

        $this->patch($id, ['activated' => true]);
        self::assertResponseStatusCodeSame(204);
        self::assertTrue($this->get($id)['activated']);

        self::assertSame([
            ['action_type' => 'disable', 'object_name' => "status-{$this->tag}"],
            ['action_type' => 'enable', 'object_name' => "status-{$this->tag}"],
        ], $this->loggedActions($id));
        self::assertSame([], $this->loggedDetails($id));
    }

    public function testAPatchThatChangesNothingLogsNothing(): void
    {
        $id = $this->insertHostCategory("same-{$this->tag}");
        $this->login();

        $this->patch($id, []);
        self::assertResponseStatusCodeSame(204);
        $this->patch($id, ['name' => "same-{$this->tag}", 'activated' => true]);
        self::assertResponseStatusCodeSame(204);

        self::assertSame([], $this->loggedActions($id));
    }

    public function testItRequiresAuthentication(): void
    {
        $this->patch($this->insertHostCategory("cat-{$this->tag}"), ['activated' => false]);

        self::assertResponseStatusCodeSame(401);
    }

    public function testAReaderOfTheHostCategoriesPageIsForbidden(): void
    {
        $id = $this->insertHostCategory("cat-{$this->tag}");
        $this->loginAsHostCategoryReader($this->connection, $this->tag);

        $response = $this->patch($id, ['activated' => false]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to update host categories', $response->toArray(false)['message']);
    }

    public function testAnUnknownCategoryOrASeverityIsNotFound(): void
    {
        $severityId = $this->insertHostCategory("sev-{$this->tag}", level: 1);
        $this->login();

        $this->patch(2147483647, ['activated' => false]);
        self::assertResponseStatusCodeSame(404);

        $this->patch($severityId, ['activated' => false]);
        self::assertResponseStatusCodeSame(404);
        self::assertSame('1', $this->connection->fetchOne('SELECT hc_activate FROM hostcategories WHERE hc_id = ?', [$severityId]));
    }

    public function testANameTakenByAnotherCategoryOrASeverityIsAConflictButNotItsOwn(): void
    {
        $id = $this->insertHostCategory("linux-{$this->tag}");
        $this->insertHostCategory("windows-{$this->tag}");
        $this->insertHostCategory("critical-{$this->tag}", level: 1);
        $this->login();

        $this->patch($id, ['name' => "WINDOWS-{$this->tag}"]);
        self::assertResponseStatusCodeSame(409);
        $this->patch($id, ['name' => "critical-{$this->tag}"]);
        self::assertResponseStatusCodeSame(409);

        $this->patch($id, ['name' => "LINUX-{$this->tag}"]);
        self::assertResponseStatusCodeSame(204);
        self::assertSame("LINUX-{$this->tag}", $this->get($id)['name']);
    }

    public function testAnInvalidValueIsRefusedOnItsField(): void
    {
        $templateId = $this->insertHost("tpl-{$this->tag}", register: '0');
        $id = $this->insertHostCategory("cat-{$this->tag}");
        $this->login();

        $this->assertRefusedOn('name', $this->patch($id, ['name' => null]));
        $this->assertRefusedOn('alias', $this->patch($id, ['alias' => ' \\']));
        $this->assertRefusedOn('host_ids_to_add', $this->patch($id, ['host_ids' => [], 'host_ids_to_add' => [1]]));
        $this->assertRefusedOn('host_ids', $this->patch($id, ['host_ids' => [$templateId]]));
        $this->assertRefusedOn('host_template_ids_to_add', $this->patch($id, ['host_template_ids_to_add' => [2147483647]]));
        self::assertSame("cat-{$this->tag}", $this->get($id)['name']);
    }

    public function testANonAdminEditorKeepsTheHostsTheyCannotSeeAndFlagsTheirAccessGroupOnAnEdit(): void
    {
        $visibleHostId = $this->insertHost("in-{$this->tag}");
        $hiddenHostId = $this->insertHost("out-{$this->tag}");
        $id = $this->insertHostCategory("cat-{$this->tag}");
        $this->link($id, $visibleHostId, $hiddenHostId);
        $user = $this->loginAsHostCategoryEditor($this->connection, $this->tag);
        $this->grantHostCategories($this->connection, $user['accessGroupId'], [$id], $this->tag);
        $this->grantHosts($this->realTimeConnection, $user['accessGroupId'], [$visibleHostId]);
        $this->resetChangedFlag($user['accessGroupId']);

        $this->assertRefusedOn('host_ids_to_add', $this->patch($id, ['host_ids_to_add' => [$hiddenHostId]]));
        $this->patch($id, ['activated' => false]);
        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, $this->intValue('SELECT acl_group_changed FROM acl_groups WHERE acl_group_id = ?', [$user['accessGroupId']]));

        $this->patch($id, ['host_ids' => []]);

        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->get($id)['hosts']);
        self::assertEquals(
            [$hiddenHostId],
            $this->connection->fetchFirstColumn('SELECT host_host_id FROM hostcategories_relation WHERE hostcategories_hc_id = ?', [$id]),
        );
        self::assertSame(1, $this->intValue('SELECT acl_group_changed FROM acl_groups WHERE acl_group_id = ?', [$user['accessGroupId']]));
    }

    public function testACategoryOutOfANonAdminsScopeIsNotFound(): void
    {
        $id = $this->insertHostCategory("cat-{$this->tag}");
        $otherId = $this->insertHostCategory("other-{$this->tag}");
        $user = $this->loginAsHostCategoryEditor($this->connection, $this->tag);
        $this->grantHostCategories($this->connection, $user['accessGroupId'], [$otherId], $this->tag);

        $this->patch($id, ['activated' => false]);

        self::assertResponseStatusCodeSame(404);
        self::assertSame('1', $this->connection->fetchOne('SELECT hc_activate FROM hostcategories WHERE hc_id = ?', [$id]));
    }

    /**
     * @param array<string, mixed> $body
     */
    private function patch(int $id, array $body): ResponseInterface
    {
        return $this->request('PATCH', self::URI . '/' . $id, [
            'headers' => self::PATCH_HEADERS,
            'body' => json_encode($body === [] ? new \stdClass() : $body, JSON_THROW_ON_ERROR),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function get(int $id): array
    {
        $body = $this->request('GET', self::URI . '/' . $id, ['headers' => self::JSON])->toArray();
        Assert::isMap($body);

        return $body;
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

    private function resetChangedFlag(int $accessGroupId): void
    {
        $this->connection->update('acl_groups', ['acl_group_changed' => '0'], ['acl_group_id' => $accessGroupId]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loggedActions(int $id): array
    {
        return $this->realTimeConnection->fetchAllAssociative(
            "SELECT action_type, object_name FROM log_action WHERE object_type = 'hostcategories' AND object_id = ? ORDER BY action_log_id",
            [$id],
        );
    }

    /**
     * @return array<mixed>
     */
    private function loggedDetails(int $id): array
    {
        return $this->realTimeConnection->fetchAllKeyValue(
            "SELECT lam.field_name, lam.field_value
             FROM log_action_modification lam
             INNER JOIN log_action la ON la.action_log_id = lam.action_log_id
             WHERE la.object_type = 'hostcategories' AND la.object_id = ?",
            [$id],
        );
    }

    private function assertRefusedOn(string $field, ResponseInterface $response): void
    {
        self::assertSame(422, $response->getStatusCode());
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

    private function insertHostCategory(string $name, ?int $level = null, ?string $comment = null): int
    {
        $this->connection->insert('hostcategories', [
            'hc_name' => $name,
            'hc_alias' => $name,
            'hc_comment' => $comment,
            'hc_activate' => '1',
            'level' => $level,
        ]);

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

    private function link(int $categoryId, int ...$hostIds): void
    {
        foreach ($hostIds as $hostId) {
            $this->connection->insert('hostcategories_relation', ['hostcategories_hc_id' => $categoryId, 'host_host_id' => $hostId]);
        }
    }
}
