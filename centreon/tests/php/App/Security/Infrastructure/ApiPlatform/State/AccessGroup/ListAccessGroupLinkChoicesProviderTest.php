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

use Webmozart\Assert\Assert;

final class ListAccessGroupLinkChoicesProviderTest extends AccessGroupApiTestCase
{
    public function testTheSelectorsOfferWhatAGroupCanBeLinkedTo(): void
    {
        $contactId = $this->insertContact('julia');
        $this->insertContact('boss', admin: true);
        $this->insertContact('template', register: 0);
        $resourceId = $this->insert('acl_resources', ['acl_res_name' => "all-{$this->tag}"]);
        $this->insert('acl_resources', ['acl_res_name' => "managed-{$this->tag}", 'locked' => 1]);
        $ldapId = $this->insert('auth_ressource', ['ar_name' => 'Paris']);
        $contactGroupId = $this->insert('contactgroup', ['cg_name' => "supervisors-{$this->tag}", 'cg_type' => 'ldap', 'ar_id' => $ldapId]);
        $menuId = $this->insert('acl_topology', ['acl_topo_name' => "menus-{$this->tag}"]);
        $actionId = $this->insert('acl_actions', ['acl_action_name' => "actions-{$this->tag}"]);
        $this->login();

        $query = ['name' => ['lk' => $this->tag]];
        $expected = [
            'contacts' => ['id' => $contactId, 'name' => "julia-{$this->tag}"],
            'contact_groups' => ['id' => $contactGroupId, 'name' => "supervisors-{$this->tag} (LDAP : Paris)"],
            'menu_accesses' => ['id' => $menuId, 'name' => "menus-{$this->tag}"],
            'action_accesses' => ['id' => $actionId, 'name' => "actions-{$this->tag}"],
            'resource_accesses' => ['id' => $resourceId, 'name' => "all-{$this->tag}"],
        ];
        foreach ($expected as $selector => $choice) {
            self::assertSame(
                [$choice],
                $this->request('GET', self::URI . "/{$selector}", ['headers' => self::JSON, 'query' => $query])->toArray(),
                $selector,
            );
        }
    }

    public function testTheChoicesArePaginated(): void
    {
        foreach (['alpha', 'beta'] as $name) {
            $this->insertContact($name);
            $this->insert('contactgroup', ['cg_name' => "{$name}-{$this->tag}"]);
        }
        $this->login();

        foreach (['contacts', 'contact_groups'] as $selector) {
            $body = $this->request('GET', self::URI . "/{$selector}", [
                'headers' => ['accept' => 'application/ld+json'],
                'query' => ['name' => ['lk' => $this->tag], 'itemsPerPage' => 1, 'page' => 2],
            ])->toArray();

            self::assertSame(2, $body['totalItems'], $selector);
            Assert::isArray($body['member']);
            self::assertSame(["beta-{$this->tag}"], array_column($body['member'], 'name'), $selector);
        }
    }

    public function testANameLegacyStoredEncodedIsReadAndFoundDecoded(): void
    {
        $id = $this->insert('acl_actions', ['acl_action_name' => "&Eacute;quipe {$this->tag}", 'acl_action_activate' => '1']);
        $this->login();

        $body = $this->request('GET', self::URI . '/action_accesses', ['headers' => self::JSON, 'query' => ['name' => ['lk' => "Équipe {$this->tag}"]]])->toArray();

        self::assertSame([[$id, "Équipe {$this->tag}"]], array_map(null, array_column($body, 'id'), array_column($body, 'name')));
    }
}
