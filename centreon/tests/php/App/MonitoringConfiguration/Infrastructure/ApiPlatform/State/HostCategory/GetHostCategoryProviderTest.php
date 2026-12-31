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
use Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\GrantsHostCategoryTopologyRole;
use Tests\App\Shared\ApiTestCase;

final class GetHostCategoryProviderTest extends ApiTestCase
{
    use GrantsHostCategoryTopologyRole;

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

    public function testItGetsAHostCategoryWithItsHostsHostTemplatesAndHostCounts(): void
    {
        $categoryId = $this->insertHostCategory("cat-{$this->tag}", alias: 'Linux servers');
        $this->connection->update('hostcategories', ['hc_comment' => 'Every distribution'], ['hc_id' => $categoryId]);
        $enabledId = $this->insertHost("b-on-{$this->tag}");
        $disabledId = $this->insertHost("a-off-{$this->tag}", activate: '0');
        $templateId = $this->insertHost("tpl-{$this->tag}", register: '0');
        $this->link($categoryId, $enabledId);
        $this->link($categoryId, $disabledId);
        $this->link($categoryId, $templateId);

        $this->login();

        $response = $this->request('GET', $this->endpoint($categoryId));
        self::assertResponseIsSuccessful();

        $body = $response->toArray();
        self::assertEquals(
            [
                'id' => $categoryId,
                'name' => "cat-{$this->tag}",
                'alias' => 'Linux servers',
                'comment' => 'Every distribution',
                'activated' => true,
                'enabled_hosts_count' => 1,
                'disabled_hosts_count' => 1,
                'hosts' => [
                    ['id' => $disabledId, 'name' => "a-off-{$this->tag}"],
                    ['id' => $enabledId, 'name' => "b-on-{$this->tag}"],
                ],
                'host_templates' => [['id' => $templateId, 'name' => "tpl-{$this->tag}"]],
            ],
            $this->withoutJsonLdKeys($body),
        );
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('GET', $this->endpoint($this->insertHostCategory("cat-{$this->tag}")));
        self::assertResponseStatusCodeSame(401);
    }

    public function testItIsForbiddenWithoutTheHostCategoriesPage(): void
    {
        $categoryId = $this->insertHostCategory("cat-{$this->tag}");
        $this->loginWithoutHostCategoriesPage($this->connection, $this->tag);

        $this->request('GET', $this->endpoint($categoryId));
        self::assertResponseStatusCodeSame(403);
    }

    public function testItIsNotFoundForAnUnknownIdOrASeverity(): void
    {
        $severityId = $this->insertHostCategory("sev-{$this->tag}", level: 1);

        $this->login();

        $this->request('GET', $this->endpoint($severityId));
        self::assertResponseStatusCodeSame(404);

        $this->request('GET', $this->endpoint(2147483647));
        self::assertResponseStatusCodeSame(404);

        $this->request('GET', $this->endpoint(0));
        self::assertResponseStatusCodeSame(404);
    }

    public function testARestrictedUserGetsOnlyAGrantedCategoryWithTheHostsTheyCanSee(): void
    {
        $grantedId = $this->insertHostCategory("in-{$this->tag}");
        $hiddenId = $this->insertHostCategory("out-{$this->tag}");
        $visibleHostId = $this->insertHost("host-in-{$this->tag}");
        $this->link($grantedId, $visibleHostId);
        $this->link($grantedId, $this->insertHost("host-out-{$this->tag}"));

        $user = $this->loginAsHostCategoryReader($this->connection, $this->tag);
        $this->grantHostCategories($this->connection, $user['accessGroupId'], [$grantedId], $this->tag);
        $this->grantHosts($this->realTimeConnection, $user['accessGroupId'], [$visibleHostId]);

        $response = $this->request('GET', $this->endpoint($grantedId));
        self::assertResponseIsSuccessful();
        self::assertEquals([['id' => $visibleHostId, 'name' => "host-in-{$this->tag}"]], $this->withoutJsonLdKeys($response->toArray())['hosts']);
        self::assertSame(1, $response->toArray()['enabled_hosts_count']);

        $this->request('GET', $this->endpoint($hiddenId));
        self::assertResponseStatusCodeSame(404);
    }

    /**
     * The body without its JSON-LD keys (`@context`, `@id`, `@var`), at every level.
     *
     * @param array<array-key, mixed> $body
     *
     * @return array<array-key, mixed>
     */
    private function withoutJsonLdKeys(array $body): array
    {
        $clean = [];
        foreach ($body as $key => $value) {
            if (is_string($key) && str_starts_with($key, '@')) {
                continue;
            }
            $clean[$key] = is_array($value) ? $this->withoutJsonLdKeys($value) : $value;
        }

        return $clean;
    }

    private function endpoint(int $id): string
    {
        return '/api/configuration/host_categories/' . $id;
    }

    private function insertHostCategory(string $name, ?int $level = null, ?string $alias = null): int
    {
        $this->connection->insert('hostcategories', ['hc_name' => $name, 'hc_alias' => $alias, 'hc_activate' => '1', 'level' => $level]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param '0'|'1' $register
     * @param '0'|'1' $activate
     */
    private function insertHost(string $name, string $register = '1', string $activate = '1'): int
    {
        $this->connection->insert('host', ['host_name' => $name, 'host_register' => $register, 'host_activate' => $activate]);

        return (int) $this->connection->lastInsertId();
    }

    private function link(int $categoryId, int $hostId): void
    {
        $this->connection->insert('hostcategories_relation', ['hostcategories_hc_id' => $categoryId, 'host_host_id' => $hostId]);
    }
}
