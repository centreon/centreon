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

namespace Tests\App\Security\Infrastructure\ApiPlatform\State\ResourceAccess;

use PHPUnit\Framework\Attributes\DataProvider;
use Webmozart\Assert\Assert;

final class ListResourceAccessesProviderTest extends ResourceAccessApiTestCase
{
    public function testItListsTheResourceAccesses(): void
    {
        $first = $this->insertResourceAccess('beta', ['acl_res_alias' => "x{$this->tag}", 'all_hosts' => '1', 'all_image_folders' => 0]);
        $this->insertResourceAccess('alpha', ['acl_res_alias' => 'z', 'acl_res_activate' => '0']);
        $this->insertResourceAccess('locked', ['locked' => 1]);
        $this->insertResourceAccess('cloud', ['cloud_specific' => 1]);
        $this->link('acl_res_group_relations', 'acl_res_id', $first, $this->insertGroup('ops'));
        $this->link('acl_res_group_relations', 'acl_res_id', $first, $this->insertGroup('rule', ['cloud_specific' => 1]));
        $this->login();

        self::assertSame(["alpha-{$this->tag}", "beta-{$this->tag}"], $this->listNames(['search' => $this->tag]));
        self::assertSame(["beta-{$this->tag}", "alpha-{$this->tag}"], $this->listNames(['search' => $this->tag, 'sort' => ['name' => 'desc']]));
        self::assertSame(["alpha-{$this->tag}"], $this->listNames(['search' => $this->tag, 'activated' => 'false']));
        self::assertSame(["beta-{$this->tag}"], $this->listNames(['search' => "x{$this->tag}"]));
        self::assertSame([], $this->listNames(['search' => "%{$this->tag}"]));
        self::assertSame(["beta-{$this->tag}"], $this->listNames(['search' => $this->tag, 'activated' => 'true']));
        self::assertSame(["beta-{$this->tag}", "alpha-{$this->tag}"], $this->listNames(['search' => $this->tag, 'sort' => ['description' => 'asc']]));
        self::assertSame(["beta-{$this->tag}", "alpha-{$this->tag}"], $this->listNames(['search' => $this->tag, 'sort' => ['activated' => 'desc']]));

        $body = $this->request('GET', self::URI, ['headers' => ['accept' => 'application/ld+json'], 'query' => ['search' => $this->tag, 'itemsPerPage' => 1, 'page' => 2]])->toArray();
        self::assertSame(2, $body['totalItems']);
        Assert::isArray($body['member']);
        Assert::isArray($body['member'][0]);
        self::assertSame([$first, 1, ['hosts']], [$body['member'][0]['id'], $body['member'][0]['access_groups_count'], $body['member'][0]['includes_all']]);
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('GET', self::URI, ['headers' => self::JSON]);

        self::assertResponseStatusCodeSame(401);
    }

    /**
     * @return iterable<string, array{?int, int, bool}>
     */
    public static function provideAccessRights(): iterable
    {
        yield 'no access to the page' => [null, 403, false];

        yield 'read-only access' => [self::ACL_ACCESS_READ_ONLY, 200, false];

        yield 'read-write access' => [self::ACL_ACCESS_READ_WRITE, 200, true];
    }

    #[DataProvider('provideAccessRights')]
    public function testTheMenuGrantsTheReadsAndTheWrites(?int $accessRight, int $readStatus, bool $canWrite): void
    {
        $id = $this->insertResourceAccess('ops');
        $this->loginAsPageUser($accessRight);

        foreach (['', "/{$id}"] as $path) {
            $this->request('GET', self::URI . $path, ['headers' => self::JSON]);
            self::assertResponseStatusCodeSame($readStatus);
        }
        foreach ([
            ['GET', '/access_groups', self::JSON, null, 200],
            ...array_map(
                static fn (string $path): array => ['GET', "/{$path}", self::JSON, null, 200],
                ['hosts', 'host_groups', 'service_groups', 'meta_services', 'image_folders', 'pollers', 'host_categories', 'service_categories'],
            ),
            ['PATCH', "/{$id}", self::PATCH, ['description' => 'x'], 200],
            ['POST', '', self::JSON, ['name' => "n-{$this->tag}"], 201],
            ['POST', '/_duplicate', self::JSON, ['ids' => [$id]], 200],
            ['DELETE', "/{$id}", self::JSON, null, 204],
        ] as [$method, $path, $headers, $json, $status]) {
            $this->request($method, self::URI . $path, ['headers' => $headers, ...($json === null ? [] : ['json' => $json])]);
            self::assertResponseStatusCodeSame($canWrite ? $status : 403, "{$method} {$path}");
        }
    }

    public function testItReadsTheIncompleteRowsOfOlderVersions(): void
    {
        $id = $this->insertResourceAccess('no status');
        $this->connection->executeStatement('UPDATE acl_resources SET acl_res_activate = NULL WHERE acl_res_id = ?', [$id]);
        $this->insert('acl_resources', ['acl_res_name' => '', 'acl_res_activate' => '1']);
        $this->login();

        self::assertSame(["no status-{$this->tag}"], $this->listNames(['search' => $this->tag, 'activated' => 'false']));
        self::assertNotContains('', $this->listNames(['pagination' => 'false']));
    }
}
