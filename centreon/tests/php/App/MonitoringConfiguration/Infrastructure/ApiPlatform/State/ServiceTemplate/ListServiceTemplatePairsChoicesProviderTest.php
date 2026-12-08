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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\ServiceTemplate;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Uid\Uuid;
use Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\GrantsServiceGroupTopologyRole;
use Tests\App\Shared\ApiTestCase;
use Webmozart\Assert\Assert;

final class ListServiceTemplatePairsChoicesProviderTest extends ApiTestCase
{
    use GrantsServiceGroupTopologyRole;
    private const URI = '/api/configuration/service_groups/service_templates';

    private Connection $connection;

    private string $tag;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        $this->tag = Uuid::v4()->toRfc4122();
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('GET', self::URI);

        self::assertResponseStatusCodeSame(401);
    }

    /**
     * @return iterable<string, array{?int}>
     */
    public static function provideRightsWithoutWrite(): iterable
    {
        yield 'no service groups page' => [null];

        yield 'service groups page read-only' => [self::ACL_ACCESS_READ_ONLY];
    }

    #[DataProvider('provideRightsWithoutWrite')]
    public function testItIsForbiddenWithoutTheServiceGroupsWriteRight(?int $accessRight): void
    {
        $this->loginAsServiceGroupUser($this->connection, $accessRight, $this->tag);

        $response = $this->request('GET', self::URI);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to access service templates', $response->toArray(false)['message']);
    }

    public function testItListsEachPairOnceByHostTemplateThenServiceTemplateWithoutAnIdentifier(): void
    {
        $webId = $this->insertHostTemplate("web-{$this->tag}");
        $dbId = $this->insertHostTemplate("db-{$this->tag}");
        $httpId = $this->insertServiceTemplate('HTTP');
        $pingId = $this->insertServiceTemplate('Ping');
        $this->link($webId, $pingId);
        $this->link($webId, $httpId);
        $this->link($dbId, $pingId);
        $this->login();

        $body = $this->request('GET', self::URI, ['query' => ['search' => $this->tag]])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame(3, $body['totalItems']);
        $member = $body['member'];
        Assert::isList($member);
        Assert::allIsArray($member);
        self::assertSame(
            [
                ['name' => "db-{$this->tag} / Ping", 'host_template' => ['id' => $dbId, 'name' => "db-{$this->tag}"], 'service_template' => ['id' => $pingId, 'name' => 'Ping']],
                ['name' => "web-{$this->tag} / HTTP", 'host_template' => ['id' => $webId, 'name' => "web-{$this->tag}"], 'service_template' => ['id' => $httpId, 'name' => 'HTTP']],
                ['name' => "web-{$this->tag} / Ping", 'host_template' => ['id' => $webId, 'name' => "web-{$this->tag}"], 'service_template' => ['id' => $pingId, 'name' => 'Ping']],
            ],
            $this->withoutJsonLdKeys($member),
        );
        // A pair has no IRI of its own: the serializer gives it a random blank node, which is not data.
        self::assertEqualsCanonicalizing(['@id', '@type', 'name', 'host_template', 'service_template'], array_keys($member[0]));
        self::assertIsString($member[0]['@id']);
        self::assertStringStartsWith('/api/.well-known/genid/', $member[0]['@id']);
    }

    public function testAUserWithTheWriteRightListsEveryPairWhateverTheirResourceAccess(): void
    {
        $hostTemplateId = $this->insertHostTemplate("web-{$this->tag}");
        $this->link($hostTemplateId, $this->insertServiceTemplate('HTTP'));
        $this->loginAsServiceGroupUser($this->connection, self::ACL_ACCESS_READ_WRITE, $this->tag);

        self::assertSame(["web-{$this->tag} / HTTP"], $this->names(['search' => $this->tag]));
    }

    public function testTheSearchMatchesTheHostTemplateOrTheServiceTemplateAndPaginates(): void
    {
        $webId = $this->insertHostTemplate("web-{$this->tag}");
        $dbId = $this->insertHostTemplate("db-{$this->tag}");
        $this->link($webId, $this->insertServiceTemplate("ping-{$this->tag}"));
        $this->link($dbId, $this->insertServiceTemplate("http-{$this->tag}"));
        $this->link($dbId, $this->insertServiceTemplate("ssh-{$this->tag}"));
        $this->login();

        self::assertSame(["web-{$this->tag} / ping-{$this->tag}"], $this->names(['search' => "web-{$this->tag}"]));
        self::assertSame(["db-{$this->tag} / http-{$this->tag}"], $this->names(['search' => "http-{$this->tag}"]));

        $page = $this->request('GET', self::URI, ['query' => ['search' => $this->tag, 'page' => '2', 'itemsPerPage' => '2']])->toArray();
        self::assertResponseStatusCodeSame(200);
        self::assertSame(3, $page['totalItems']);
        Assert::isList($page['member']);
        self::assertSame(["web-{$this->tag} / ping-{$this->tag}"], array_column($page['member'], 'name'));
    }

    public function testAnEmptySearchIsIgnored(): void
    {
        $hostTemplateId = $this->insertHostTemplate("web-{$this->tag}");
        $this->link($hostTemplateId, $this->insertServiceTemplate('HTTP'));
        $this->login();

        $all = $this->request('GET', self::URI)->toArray();
        $emptySearch = $this->request('GET', self::URI, ['query' => ['search' => '']])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertGreaterThanOrEqual(1, $all['totalItems']);
        self::assertSame($all['totalItems'], $emptySearch['totalItems']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideBadParameters(): iterable
    {
        yield 'search as an array' => [['search' => ['lk' => 'web']]];

        yield 'page not positive' => [['page' => '0']];
    }

    /**
     * @param array<string, mixed> $query
     */
    #[DataProvider('provideBadParameters')]
    public function testABadParameterIsABadRequest(array $query): void
    {
        $this->login();

        $this->request('GET', self::URI, ['query' => $query]);

        self::assertResponseStatusCodeSame(400);
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return list<string>
     */
    private function names(array $query): array
    {
        $body = $this->request('GET', self::URI, ['query' => $query])->toArray();
        self::assertResponseStatusCodeSame(200);

        /** @var list<array{name: string}> $member */
        $member = $body['member'];

        return array_column($member, 'name');
    }

    /**
     * Drops the JSON-LD keys API Platform adds to every object without an IRI (a type and a random blank node id,
     * /api/.well-known/genid/...): they are not part of the data contract.
     */
    private function withoutJsonLdKeys(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $data = [];
        foreach ($value as $key => $item) {
            if (! is_string($key) || ! str_starts_with($key, '@')) {
                $data[$key] = $this->withoutJsonLdKeys($item);
            }
        }

        return $data;
    }

    private function insertHostTemplate(string $name): int
    {
        $this->connection->insert('host', ['host_name' => $name, 'host_register' => '0', 'host_activate' => '1']);

        return (int) $this->connection->lastInsertId();
    }

    private function insertServiceTemplate(string $name): int
    {
        $this->connection->insert('service', ['service_description' => $name, 'service_register' => '0']);

        return (int) $this->connection->lastInsertId();
    }

    private function link(int $hostTemplateId, int $serviceTemplateId): void
    {
        $this->connection->insert('host_service_relation', ['host_host_id' => $hostTemplateId, 'service_service_id' => $serviceTemplateId]);
    }
}
