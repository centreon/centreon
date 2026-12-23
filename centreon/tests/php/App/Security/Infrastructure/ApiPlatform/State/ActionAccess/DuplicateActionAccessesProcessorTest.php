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

namespace Tests\App\Security\Infrastructure\ApiPlatform\State\ActionAccess;

use PHPUnit\Framework\Attributes\DataProvider;
use Webmozart\Assert\Assert;

final class DuplicateActionAccessesProcessorTest extends ActionAccessApiTestCase
{
    public function testItDuplicatesAnActionAccess(): void
    {
        $id = $this->insertActionAccess('ops', ['acl_action_description' => 'Operators', 'acl_action_activate' => '0']);
        $cloudRule = $this->insertGroup('rule', ['cloud_specific' => 1]);
        $this->link('acl_group_actions_relations', 'acl_action_id', $id, $cloudRule);
        $this->allow($id, 'top_counter', 'some_module_action');
        $this->login();

        $outcomes = $this->request('POST', self::URI . '/_duplicate', ['headers' => self::JSON, 'json' => ['ids' => [$id, 999999], 'nb_duplicates' => 2]])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame([204, 204, 404], array_column($outcomes, 'status'));
        self::assertSame([999999], array_column($outcomes, 'source_id'));
        $copyId = $this->connection->fetchOne('SELECT acl_action_id FROM acl_actions WHERE acl_action_name = ?', ["ops-{$this->tag}_2"]);
        Assert::integerish($copyId);
        $copyId = (int) $copyId;
        self::assertSame(1, $this->countRows('log_action', ['object_type' => 'action access', 'object_id' => $copyId, 'action_type' => 'a']));
        self::assertSame(1, $this->countRows('acl_actions', ['acl_action_id' => $copyId, 'acl_action_description' => 'Operators', 'acl_action_activate' => '0']));
        self::assertSame(['some_module_action', 'top_counter'], $this->storedActions($copyId), 'an action the platform does not know is copied too');
        self::assertSame(1, $this->countRows('acl_group_actions_relations', ['acl_action_id' => $copyId, 'acl_group_id' => $cloudRule]));
    }

    public function testANameWithForbiddenCharactersStaysEncoded(): void
    {
        $id = $this->insert('acl_actions', ['acl_action_name' => "&lt;ops&gt; {$this->tag}", 'acl_action_activate' => '1']);
        $this->login();

        $this->request('POST', self::URI . '/_duplicate', ['headers' => self::JSON, 'json' => ['ids' => [$id]]]);
        $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => ['activated' => false]]);

        self::assertSame(1, $this->countRows('acl_actions', ['acl_action_name' => "&lt;ops&gt; {$this->tag}_1"]));
        self::assertSame(1, $this->countRows('acl_actions', ['acl_action_name' => "&lt;ops&gt; {$this->tag}", 'acl_action_activate' => '0']));
    }

    public function testItRefusesACopyWhoseNameWouldBeTooLong(): void
    {
        $id = $this->insert('acl_actions', ['acl_action_name' => str_pad($this->tag, 255, 'n'), 'acl_action_activate' => '1']);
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

    public function testTheCopyKeepsTheDescriptionAsItIsStored(): void
    {
        $description = str_pad("&lt;{$this->tag}&gt; R&amp;D", 255, 'd');
        $id = $this->insertActionAccess('ops', ['acl_action_description' => $description]);
        $this->login();

        $this->request('POST', self::URI . '/_duplicate', ['headers' => self::JSON, 'json' => ['ids' => [$id]]]);

        self::assertSame(1, $this->countRows('acl_actions', ['acl_action_name' => "ops-{$this->tag}_1", 'acl_action_description' => $description]));
        self::assertSame(["ops-{$this->tag}", "ops-{$this->tag}_1"], $this->listNames(['search' => "<{$this->tag}> R&D"]));
    }

    public function testItRefusesACopyWhoseEncodedNameWouldBeTooLong(): void
    {
        $id = $this->insert('acl_actions', ['acl_action_name' => str_pad("&lt;{$this->tag}", 254, 'n'), 'acl_action_activate' => '1']);
        $this->login();

        $outcomes = $this->request('POST', self::URI . '/_duplicate', ['headers' => self::JSON, 'json' => ['ids' => [$id]]])->toArray();

        self::assertSame([[422, $id]], array_map(null, array_column($outcomes, 'status'), array_column($outcomes, 'source_id')));
    }
}
