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

final class CreateAccessGroupProcessorTest extends AccessGroupApiTestCase
{
    public function testItCreatesAGroupWithItsLinks(): void
    {
        $contactId = $this->insertContact('julia');
        $contactGroupId = $this->insert('contactgroup', ['cg_name' => "supervisors-{$this->tag}"]);
        $menuId = $this->insert('acl_topology', ['acl_topo_name' => "menus-{$this->tag}"]);
        $actionId = $this->insert('acl_actions', ['acl_action_name' => "actions-{$this->tag}"]);
        $resourceId = $this->insert('acl_resources', ['acl_res_name' => "resources-{$this->tag}"]);
        $this->login();

        $body = $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => [
            'name' => "  Équipe de nuit {$this->tag} ",
            'alias' => 'Nuit',
            'contact_ids' => [$contactId, $contactId],
            'contact_group_ids' => [$contactGroupId],
            'menu_access_ids' => [$menuId],
            'action_access_ids' => [$actionId],
            'resource_access_ids' => [$resourceId],
        ]])->toArray();

        self::assertResponseStatusCodeSame(201);
        $id = $body['id'];
        Assert::integer($id);
        $expected = [
            'id' => $id,
            'name' => "Équipe de nuit {$this->tag}",
            'alias' => 'Nuit',
            'activated' => true,
            'contacts' => [['id' => $contactId, 'name' => "julia-{$this->tag}", 'is_administrator' => false]],
            'contact_groups' => [['id' => $contactGroupId, 'name' => "supervisors-{$this->tag}"]],
            'menu_accesses' => [['id' => $menuId, 'name' => "menus-{$this->tag}"]],
            'action_accesses' => [['id' => $actionId, 'name' => "actions-{$this->tag}"]],
            'resource_accesses' => [['id' => $resourceId, 'name' => "resources-{$this->tag}"]],
            'identity_provider_rules_count' => 0,
        ];
        self::assertEquals($expected, $body);
        self::assertEquals($expected, $this->request('GET', self::URI . "/{$id}", ['headers' => self::JSON])->toArray());
        self::assertSame(1, $this->countRows('acl_groups', ['acl_group_id' => $id, 'acl_group_changed' => 1, 'cloud_specific' => 0]));
        self::assertSame(1, $this->countRows('log_action', ['object_type' => 'access group', 'object_id' => $id, 'action_type' => 'a']));
    }

    public function testItRefusesANameAlreadyTakenWhateverItsCaseAndAccents(): void
    {
        $this->insertGroup('Équipe');
        $this->login();

        $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "équipe-{$this->tag}", 'alias' => 'x']]);

        self::assertResponseStatusCodeSame(409);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideInvalidInputs(): iterable
    {
        yield 'blank name' => [['name' => '  ']];

        yield 'HTML entity in the name' => [['name' => '&lt;ops&gt;']];

        yield 'nested HTML entity in the name' => [['name' => 'R&amp;lt;D']];

        yield 'forbidden characters in the name' => [['name' => '<b>ops</b>']];

        yield 'name too long' => [['name' => str_repeat('a', 256)]];

        yield 'blank alias' => [['alias' => '  ']];

        yield 'forbidden characters in the alias' => [['alias' => '<b>ops</b>']];

        yield 'alias too long' => [['alias' => str_repeat('a', 256)]];

        yield 'id that is not a number' => [['contact_ids' => ['one']]];

        yield 'null id' => [['contact_ids' => [null]]];

        yield 'unknown contact group' => [['contact_group_ids' => [999999]]];

        yield 'unknown menu access' => [['menu_access_ids' => [999999]]];
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('provideInvalidInputs')]
    public function testItRefusesAnInvalidInput(array $input): void
    {
        $this->login();

        $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "ops-{$this->tag}", 'alias' => 'Ops', ...$input]]);

        self::assertResponseStatusCodeSame(422);
    }

    public function testItCreatesADisabledGroup(): void
    {
        $this->login();

        $body = $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "ops-{$this->tag}", 'alias' => 'Ops', 'activated' => false]])->toArray();

        self::assertResponseStatusCodeSame(201);
        self::assertFalse($body['activated']);
        self::assertSame(1, $this->countRows('acl_groups', ['acl_group_name' => "ops-{$this->tag}", 'acl_group_activate' => '0']));
    }

    public function testItLimitsTheNumberOfLinks(): void
    {
        $this->login();

        $response = $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "ops-{$this->tag}", 'alias' => 'Ops', 'contact_ids' => range(1, 10001)]]);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('10000 elements or less', $response->getContent(false));
    }

    public function testItReportsEveryListWithAnUnknownId(): void
    {
        $this->login();

        $response = $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "ops-{$this->tag}", 'alias' => 'Ops', 'contact_ids' => [999999], 'menu_access_ids' => [999999]]]);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('contact_ids', $response->getContent(false));
        self::assertStringContainsString('menu_access_ids', $response->getContent(false));
    }

    public function testItRefusesTheNameOfACloudRule(): void
    {
        $this->insertGroup('ops', ['cloud_specific' => 1]);
        $this->login();

        $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "ops-{$this->tag}", 'alias' => 'Ops']]);

        self::assertResponseStatusCodeSame(409);
    }

    public function testItRefusesTheTargetsThePageDoesNotOffer(): void
    {
        $managedId = $this->insert('acl_resources', ['acl_res_name' => 'managed', 'locked' => 1]);
        $templateId = $this->insertContact('template', register: 0);
        $this->login();

        foreach ([['resource_access_ids' => [$managedId]], ['contact_ids' => [$templateId]]] as $links) {
            $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "ops-{$this->tag}", 'alias' => 'Ops', ...$links]]);
            self::assertResponseStatusCodeSame(422);
        }
    }
}
