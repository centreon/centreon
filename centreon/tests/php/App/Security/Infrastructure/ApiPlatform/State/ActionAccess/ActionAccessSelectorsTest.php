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

use App\Security\Domain\Aggregate\AccessActionEnum;

final class ActionAccessSelectorsTest extends ActionAccessApiTestCase
{
    public function testItListsTheActionsOfThePlatform(): void
    {
        $this->login();
        $this->connection->executeStatement("DELETE FROM informations WHERE `key` = 'isRemote'");

        /** @var list<array{id: string, category: string}> $actions */
        $actions = $this->request('GET', self::URI . '/actions', ['headers' => self::JSON])->toArray();
        self::assertSame(['id' => 'top_counter', 'category' => 'global'], $actions[0]);
        self::assertCount(count(AccessActionEnum::cases()), $actions);

        $body = $this->request('GET', self::URI . '/actions', ['headers' => ['accept' => 'application/ld+json']])->toArray();
        self::assertSame(count(AccessActionEnum::cases()), $body['totalItems']);
        self::assertIsArray($body['member']);
        self::assertCount(count(AccessActionEnum::cases()), $body['member']);

        $this->connection->insert('informations', ['`key`' => 'isRemote', '`value`' => 'yes']);

        /** @var list<array{id: string, category: string}> $actions */
        $actions = $this->request('GET', self::URI . '/actions', ['headers' => self::JSON])->toArray();
        $all = array_map(static fn (AccessActionEnum $action): string => $action->value, AccessActionEnum::cases());
        self::assertSame(
            [
                'service_checks',
                'service_notifications',
                'service_event_handler',
                'service_flap_detection',
                'service_passive_checks',
                'host_checks',
                'host_notifications',
                'host_event_handler',
                'host_flap_detection',
                'host_checks_for_services',
                'host_notifications_for_services',
            ],
            array_values(array_diff($all, array_column($actions, 'id'))),
        );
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
