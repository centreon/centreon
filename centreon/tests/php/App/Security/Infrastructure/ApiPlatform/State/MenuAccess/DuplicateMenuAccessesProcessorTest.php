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

namespace Tests\App\Security\Infrastructure\ApiPlatform\State\MenuAccess;

use PHPUnit\Framework\Attributes\DataProvider;
use Webmozart\Assert\Assert;

final class DuplicateMenuAccessesProcessorTest extends MenuAccessApiTestCase
{
    public function testItDuplicatesAMenuAccess(): void
    {
        $id = $this->insertMenuAccess('ops', ['acl_topo_alias' => 'Operators', 'acl_comments' => 'c', 'acl_topo_activate' => '0']);
        $cloudRule = $this->insertGroup('rule', ['cloud_specific' => 1]);
        $this->link('acl_group_topology_relations', 'acl_topology_id', $id, $cloudRule);
        $page = $this->pageId(504);
        $this->give($id, $page, self::ACL_ACCESS_READ_ONLY);
        $this->login();

        $outcomes = $this->request('POST', self::URI . '/_duplicate', ['headers' => self::JSON, 'json' => ['ids' => [$id, 999999], 'nb_duplicates' => 2]])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame([204, 204, 404], array_column($outcomes, 'status'));
        self::assertSame([999999], array_column($outcomes, 'source_id'));
        $copyId = $this->connection->fetchOne('SELECT acl_topo_id FROM acl_topology WHERE acl_topo_name = ?', ["ops-{$this->tag}_2"]);
        Assert::integerish($copyId);
        $copyId = (int) $copyId;
        self::assertSame(1, $this->countRows('log_action', ['object_type' => 'menu access', 'object_id' => $copyId, 'action_type' => 'a']));
        self::assertSame(1, $this->countRows('acl_topology', ['acl_topo_id' => $copyId, 'acl_topo_alias' => 'Operators', 'acl_comments' => 'c', 'acl_topo_activate' => '0']));
        self::assertSame(1, $this->countRows('acl_topology_relations', ['acl_topo_id' => $copyId, 'topology_topology_id' => $page, 'access_right' => self::ACL_ACCESS_READ_ONLY]));
        self::assertSame(1, $this->countRows('acl_group_topology_relations', ['acl_topology_id' => $copyId, 'acl_group_id' => $cloudRule]));
    }

    public function testItRefusesACopyWhoseNameWouldBeTooLong(): void
    {
        $id = $this->insert('acl_topology', ['acl_topo_name' => str_pad($this->tag, 255, 'n'), 'acl_topo_activate' => '1']);
        $this->login();

        $outcomes = $this->request('POST', self::URI . '/_duplicate', ['headers' => self::JSON, 'json' => ['ids' => [$id]]])->toArray();

        self::assertSame([[422, $id]], array_map(null, array_column($outcomes, 'status'), array_column($outcomes, 'source_id')));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideInvalidDuplications(): iterable
    {
        yield 'nothing to duplicate' => [['ids' => []]];

        yield 'null id' => [['ids' => [null]]];

        yield 'too many of them' => [['ids' => range(1, 101)]];

        yield 'no copy' => [['ids' => [1], 'nb_duplicates' => 0]];

        yield 'too many copies' => [['ids' => [1], 'nb_duplicates' => 11]];
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('provideInvalidDuplications')]
    public function testItRefusesAnInvalidInput(array $input): void
    {
        $this->login();

        $this->request('POST', self::URI . '/_duplicate', ['headers' => self::JSON, 'json' => $input]);

        self::assertResponseStatusCodeSame(422);
    }

    public function testACopyKeepsTheTextsEncodedAsTheirOriginal(): void
    {
        $alias = str_pad("&lt;{$this->tag}&gt;", 255, 'a');
        $id = $this->insert('acl_topology', ['acl_topo_name' => "&lt;ops&gt; {$this->tag}", 'acl_topo_alias' => $alias, 'acl_topo_activate' => '1']);
        $this->login();

        $this->request('POST', self::URI . '/_duplicate', ['headers' => self::JSON, 'json' => ['ids' => [$id]]]);

        self::assertSame(1, $this->countRows('acl_topology', ['acl_topo_name' => "&lt;ops&gt; {$this->tag}_1", 'acl_topo_alias' => $alias]));
    }

    public function testItRefusesACopyWhoseEncodedNameWouldBeTooLong(): void
    {
        $id = $this->insert('acl_topology', ['acl_topo_name' => str_pad("&lt;{$this->tag}", 254, 'n'), 'acl_topo_activate' => '1']);
        $this->login();

        $outcomes = $this->request('POST', self::URI . '/_duplicate', ['headers' => self::JSON, 'json' => ['ids' => [$id]]])->toArray();

        self::assertSame([[422, $id]], array_map(null, array_column($outcomes, 'status'), array_column($outcomes, 'source_id')));
    }
}
