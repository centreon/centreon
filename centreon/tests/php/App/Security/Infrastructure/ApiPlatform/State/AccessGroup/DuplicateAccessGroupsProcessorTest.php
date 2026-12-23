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

final class DuplicateAccessGroupsProcessorTest extends AccessGroupApiTestCase
{
    public function testItDuplicatesAGroup(): void
    {
        $id = $this->insertGroup('ops', ['acl_group_alias' => 'Operators', 'acl_group_activate' => '0', 'acl_group_changed' => 0]);
        $actionId = $this->insert('acl_actions', ['acl_action_name' => 'a']);
        $this->link('acl_group_actions_relations', 'acl_action_id', $actionId, $id);
        $managedId = $this->insert('acl_resources', ['acl_res_name' => 'managed', 'locked' => 1]);
        $this->link('acl_res_group_relations', 'acl_res_id', $managedId, $id);
        $this->login();

        $response = $this->request('POST', self::URI . '/_duplicate', ['headers' => self::JSON, 'json' => ['ids' => [$id, 999999], 'nb_duplicates' => 2]]);

        self::assertResponseStatusCodeSame(200);
        self::assertSame([204, 204, 404], array_column($response->toArray(), 'status'));
        self::assertSame([999999], array_column($response->toArray(), 'source_id'));
        $copyId = $this->connection->fetchOne('SELECT acl_group_id FROM acl_groups WHERE acl_group_name = ?', ["ops-{$this->tag}_2"]);
        Assert::integerish($copyId);
        $copyId = (int) $copyId;
        self::assertSame(1, $this->countRows('acl_groups', ['acl_group_id' => $copyId, 'acl_group_alias' => 'Operators', 'acl_group_activate' => '0', 'acl_group_changed' => 1]));
        self::assertSame(1, $this->countRows('acl_group_actions_relations', ['acl_group_id' => $copyId, 'acl_action_id' => $actionId]));
        self::assertSame(1, $this->countRows('acl_res_group_relations', ['acl_group_id' => $copyId, 'acl_res_id' => $managedId]), 'a managed resource access is copied too');
    }

    public function testThePageReadsOneMemberPerOutcome(): void
    {
        $id = $this->insertGroup('ops');
        $this->login();

        $body = $this->request('POST', self::URI . '/_duplicate', ['headers' => ['accept' => 'application/ld+json'], 'json' => ['ids' => [$id, 999999]]])->toArray();

        self::assertResponseStatusCodeSame(200);
        Assert::isArray($body['member']);
        self::assertSame([204, 404], array_column($body['member'], 'status'));
        self::assertSame([999999], array_column($body['member'], 'source_id'));
    }

    public function testItDoesNotDuplicateACloudRule(): void
    {
        $id = $this->insertGroup('rule', ['cloud_specific' => 1]);
        $this->login();

        $response = $this->request('POST', self::URI . '/_duplicate', ['headers' => self::JSON, 'json' => ['ids' => [$id]]]);

        self::assertSame([404], array_column($response->toArray(), 'status'));
        self::assertSame(0, $this->countRows('acl_groups', ['acl_group_name' => "rule-{$this->tag}_1"]));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideInvalidInputs(): iterable
    {
        yield 'no group' => [['ids' => []]];

        yield 'null id' => [['ids' => [null]]];

        yield 'too many groups' => [['ids' => range(1, 101)]];

        yield 'no copy' => [['ids' => [1], 'nb_duplicates' => 0]];

        yield 'too many copies' => [['ids' => [1], 'nb_duplicates' => 11]];
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('provideInvalidInputs')]
    public function testItRefusesAnInvalidInput(array $input): void
    {
        $this->login();

        $this->request('POST', self::URI . '/_duplicate', ['headers' => self::JSON, 'json' => $input]);

        self::assertResponseStatusCodeSame(422);
    }

    public function testACopyKeepsTheTextsEncodedAsTheirOriginal(): void
    {
        $alias = str_pad("&lt;{$this->tag}&gt;", 255, 'a');
        $id = $this->insert('acl_groups', ['acl_group_name' => "&lt;ops&gt; {$this->tag}", 'acl_group_alias' => $alias, 'acl_group_activate' => '1']);
        $this->login();

        $this->request('POST', self::URI . '/_duplicate', ['headers' => self::JSON, 'json' => ['ids' => [$id]]]);

        self::assertSame(1, $this->countRows('acl_groups', ['acl_group_name' => "&lt;ops&gt; {$this->tag}_1", 'acl_group_alias' => $alias]));
    }

    public function testItRefusesACopyWhoseEncodedNameWouldBeTooLong(): void
    {
        $id = $this->insert('acl_groups', ['acl_group_name' => str_pad("&lt;{$this->tag}", 254, 'n'), 'acl_group_activate' => '1']);
        $this->login();

        $outcomes = $this->request('POST', self::URI . '/_duplicate', ['headers' => self::JSON, 'json' => ['ids' => [$id]]])->toArray();

        self::assertSame([[422, $id]], array_map(null, array_column($outcomes, 'status'), array_column($outcomes, 'source_id')));
    }
}
