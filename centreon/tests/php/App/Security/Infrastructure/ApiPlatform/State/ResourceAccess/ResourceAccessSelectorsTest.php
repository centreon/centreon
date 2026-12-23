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

final class ResourceAccessSelectorsTest extends ResourceAccessApiTestCase
{
    /**
     * @return iterable<string, array{string, string, array<string, int|string>}>
     */
    public static function provideTargets(): iterable
    {
        yield 'hosts' => ['hosts', 'host', ['host_name' => '%s', 'host_register' => '1']];

        yield 'host groups' => ['host_groups', 'hostgroup', ['hg_name' => '%s']];

        yield 'service groups' => ['service_groups', 'servicegroup', ['sg_name' => '%s', 'sg_alias' => 'x']];

        yield 'meta services' => ['meta_services', 'meta_service', ['meta_name' => '%s']];

        yield 'image folders' => ['image_folders', 'view_img_dir', ['dir_name' => '%s']];

        yield 'pollers' => ['pollers', 'nagios_server', ['name' => '%s', 'uid' => 1]];

        yield 'host categories' => ['host_categories', 'hostcategories', ['hc_name' => '%s', 'hc_alias' => 'x']];

        yield 'service categories' => ['service_categories', 'service_categories', ['sc_name' => '%s', 'sc_description' => 'x']];
    }

    /**
     * @param array<string, int|string> $columns
     */
    #[DataProvider('provideTargets')]
    public function testItListsTheTargetsToChooseFromAndLinksOne(string $path, string $table, array $columns): void
    {
        $name = "t-{$this->tag}";
        $targetId = $this->insert($table, array_map(static fn (int|string $value): int|string => $value === '%s' ? $name : $value, $columns));
        $id = $this->insertResourceAccess('ops', ['all_image_folders' => 0]);
        $this->login();

        $body = $this->request('GET', self::URI . "/{$path}", ['headers' => self::JSON, 'query' => ['name' => ['lk' => $this->tag]]])->toArray();
        self::assertSame([['id' => $targetId, 'name' => $name]], $body);

        $key = ($path === 'host_categories' || $path === 'service_categories' ? mb_substr($path, 0, -3) . 'y' : mb_substr($path, 0, -1)) . '_ids';
        $body = $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => [$key => [$targetId]]])->toArray();
        self::assertSame([['id' => $targetId, 'name' => $name]], $body[$path]);
        self::assertSame($body[$path], $this->request('GET', self::URI . "/{$id}", ['headers' => self::JSON])->toArray()[$path]);

        $body = $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "new-{$this->tag}", 'all_image_folders' => false, $key => [$targetId]]])->toArray();
        self::assertSame([['id' => $targetId, 'name' => $name]], $body[$path]);
    }

    public function testAHostTemplateIsNotAHost(): void
    {
        $this->insertHost('template', '0');
        $this->login();

        self::assertSame([], $this->request('GET', self::URI . '/hosts', ['headers' => self::JSON, 'query' => ['name' => ['lk' => $this->tag]]])->toArray());
    }

    public function testItListsTheAccessGroupsToLink(): void
    {
        $id = $this->insertGroup('ops');
        $this->insertGroup('rule', ['cloud_specific' => 1]);
        $this->login();

        $body = $this->request('GET', self::URI . '/access_groups', ['headers' => self::JSON, 'query' => ['name' => ['lk' => $this->tag]]])->toArray();

        self::assertSame([['id' => $id, 'name' => "ops-{$this->tag}"]], $body);
    }
}
