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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphTemplate;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\GraphTemplateApiTestTrait;
use Tests\App\Shared\ApiTestCase;
use Webmozart\Assert\Assert;

/**
 * The HTTP wiring of listing and reading templates: routes, access gates, filters, sort and the read shape.
 */
final class ListGraphTemplatesProviderTest extends ApiTestCase
{
    use GraphTemplateApiTestTrait;
    private const URI = '/api/configuration/graph_templates';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGraphTemplateFixtures();
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('GET', self::URI);
        self::assertResponseStatusCodeSame(401);

        $this->request('GET', self::URI . '/1');
        self::assertResponseStatusCodeSame(401);
    }

    public function testItListsAPageOfTheTemplatesMatchingTheSearch(): void
    {
        $this->insertGraphTemplate("{$this->tag} a");
        $secondId = $this->insertGraphTemplate("{$this->tag} b", ['base' => 1024, 'lower_limit' => -1.5, 'comment' => 'note']);
        $this->insertGraphTemplate("{$this->tag} c");
        $this->insertGraphTemplate('other');
        $this->connection->insert('meta_service', ['meta_name' => $this->tag, 'graph_id' => $secondId]);
        $this->loginAsGraphTemplateUser(self::ACL_ACCESS_READ_ONLY);

        $body = $this->request('GET', self::URI, ['query' => ['search' => $this->tag, 'page' => '2', 'itemsPerPage' => '1']])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame(3, $body['totalItems']);
        $member = $body['member'];
        Assert::isList($member);
        Assert::allIsArray($member);
        self::assertCount(1, $member);
        self::assertSame("/api/configuration/graph_templates/{$secondId}", $member[0]['@id']);
        self::assertSame([
            'id' => $secondId,
            'name' => "{$this->tag} b",
            'base' => 1024,
            'minimum_value' => -1.5,
            'is_default' => false,
            'comment' => 'note',
            'usage' => ['services' => 0, 'meta_services' => 1, 'commands' => 0],
        ], $this->withoutJsonLdKeys($member[0]));
    }

    public function testItReadsATemplateAndLeavesItsNullValuesOut(): void
    {
        $id = $this->insertGraphTemplate("{$this->tag} a", ['lower_limit' => null]);
        $this->loginAsGraphTemplateUser(self::ACL_ACCESS_READ_ONLY);

        $body = $this->request('GET', self::URI . "/{$id}")->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame("/api/configuration/graph_templates/{$id}", $body['@id']);
        self::assertSame([
            'id' => $id,
            'name' => "{$this->tag} a",
            'base' => 1000,
            'is_default' => false,
            'usage' => ['services' => 0, 'meta_services' => 0, 'commands' => 0],
        ], $this->withoutJsonLdKeys($body));
    }

    public function testAUserWithThePageReadWriteOnlyListsAndReads(): void
    {
        $id = $this->insertGraphTemplate("{$this->tag} a");
        $this->loginAsGraphTemplateUser(self::ACL_ACCESS_READ_WRITE);

        self::assertSame(["{$this->tag} a"], $this->names(['search' => $this->tag]));
        self::assertResponseStatusCodeSame(200);

        $this->request('GET', self::URI . "/{$id}");
        self::assertResponseStatusCodeSame(200);
    }

    public function testATemplateLegacyStoredHtmlEncodedReadsDecoded(): void
    {
        $id = $this->insertGraphTemplate(htmlentities("{$this->tag} Mémoire & swap", ENT_QUOTES, 'UTF-8'), ['comment' => htmlentities("a & 'b'", ENT_QUOTES, 'UTF-8')]);
        $this->login();

        self::assertSame(["{$this->tag} Mémoire & swap"], $this->names(['search' => "{$this->tag} Mémoire &"]));
        $body = $this->request('GET', self::URI . "/{$id}")->toArray();
        self::assertSame(["{$this->tag} Mémoire & swap", "a & 'b'"], [$body['name'], $body['comment']]);
    }

    public function testAnUnknownTemplateIsNotFound(): void
    {
        $this->login();

        $this->request('GET', self::URI . '/999999999');

        self::assertResponseStatusCodeSame(404);
    }

    public function testItFiltersAndSorts(): void
    {
        $this->insertGraphTemplate("{$this->tag} b", ['base' => 1024]);
        $this->insertGraphTemplate("{$this->tag} a");
        $defaultId = $this->insertGraphTemplate("{$this->tag} c");
        $this->connection->executeStatement("UPDATE giv_graphs_template SET default_tpl1 = '0'");
        $this->connection->update('giv_graphs_template', ['default_tpl1' => '1'], ['graph_id' => $defaultId]);
        $this->login();

        self::assertSame(["{$this->tag} a", "{$this->tag} b", "{$this->tag} c"], $this->names(['search' => $this->tag]));
        self::assertSame(["{$this->tag} b"], $this->names(['name' => ['lk' => "{$this->tag} b"]]));
        self::assertSame(["{$this->tag} b", "{$this->tag} a", "{$this->tag} c"], $this->names(['search' => $this->tag, 'sort' => ['base' => 'desc', 'name' => 'asc']]));
        self::assertSame(["{$this->tag} c", "{$this->tag} a", "{$this->tag} b"], $this->names(['search' => $this->tag, 'sort' => ['is_default' => 'desc', 'name' => 'asc']]));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function badParameters(): iterable
    {
        yield 'unknown sort field' => [['sort' => ['comment' => 'asc']]];

        yield 'invalid sort direction' => [['sort' => ['name' => 'up']]];

        yield 'scalar name filter' => [['name' => 'a']];
    }

    /**
     * @param array<string, mixed> $query
     */
    #[DataProvider('badParameters')]
    public function testABadParameterIsABadRequest(array $query): void
    {
        $this->login();

        $this->request('GET', self::URI, ['query' => $query]);

        self::assertResponseStatusCodeSame(400);
    }

    public function testItIsForbiddenWithoutThePage(): void
    {
        $id = $this->insertGraphTemplate("{$this->tag} a");
        $this->loginAsGraphTemplateUser(null);

        $response = $this->request('GET', self::URI);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to list graph templates', $response->toArray(false)['message']);

        $this->request('GET', self::URI . "/{$id}");
        self::assertResponseStatusCodeSame(403);
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return list<string>
     */
    private function names(array $query): array
    {
        $member = $this->request('GET', self::URI, ['query' => $query])->toArray()['member'];
        Assert::isList($member);
        Assert::allIsArray($member);

        $names = array_column($member, 'name');
        Assert::allString($names);

        return $names;
    }
}
