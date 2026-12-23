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

final class CreateActionAccessProcessorTest extends ActionAccessApiTestCase
{
    public function testItCreatesAnActionAccess(): void
    {
        $groupId = $this->insertGroup('ops');
        $this->login();

        $body = $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => [
            'name' => "  Équipe {$this->tag} ",
            'description' => ' Nuit ',
            'access_group_ids' => [$groupId, $groupId],
            'actions' => ['host_comment', 'top_counter', 'host_comment'],
        ]])->toArray();

        self::assertResponseStatusCodeSame(201);
        $id = $body['id'];
        Assert::integer($id);
        $expected = [
            'id' => $id,
            'name' => "Équipe {$this->tag}",
            'description' => 'Nuit',
            'activated' => true,
            'access_groups' => [['id' => $groupId, 'name' => "ops-{$this->tag}"]],
            'actions' => ['top_counter', 'host_comment'],
        ];
        self::assertEquals($expected, $body);
        self::assertEquals($expected, $this->request('GET', self::URI . "/{$id}", ['headers' => self::JSON])->toArray());
        self::assertSame(['host_comment', 'top_counter'], $this->storedActions($id));
        self::assertSame(1, $this->countRows('log_action', ['object_type' => 'action access', 'object_id' => $id, 'action_type' => 'a']));
    }

    public function testItReadsANameStoredByLegacyAndRefusesToTakeItAgain(): void
    {
        $id = $this->insert('acl_actions', ['acl_action_name' => "&Eacute;quipe {$this->tag}", 'acl_action_activate' => '1']);
        $this->login();

        self::assertSame("Équipe {$this->tag}", $this->request('GET', self::URI . "/{$id}", ['headers' => self::JSON])->toArray()['name']);
        self::assertSame(["Équipe {$this->tag}"], $this->listNames(['search' => "Équipe {$this->tag}"]));

        $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "Équipe {$this->tag}"]]);
        self::assertResponseStatusCodeSame(409);
    }

    public function testANameIsTakenWhateverItsCase(): void
    {
        $this->insertActionAccess('ops');
        $this->login();

        $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "OPS-{$this->tag}"]]);

        self::assertResponseStatusCodeSame(409);
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('provideInvalidInputs')]
    public function testItRefusesAnInvalidInput(array $input): void
    {
        $this->login();

        $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "new-{$this->tag}", ...$input]]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testItRefusesAnUnknownAction(): void
    {
        $this->login();

        $response = $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "new-{$this->tag}", 'actions' => ['all']]]);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(0, $this->countRows('acl_actions', ['acl_action_name' => "new-{$this->tag}"]));
    }

    public function testItCanBeCreatedDisabled(): void
    {
        $this->login();

        $body = $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "ops-{$this->tag}", 'activated' => false]])->toArray();

        self::assertFalse($body['activated']);
        self::assertSame(1, $this->countRows('acl_actions', ['acl_action_activate' => '0', 'acl_action_name' => "ops-{$this->tag}"]));
    }

    public function testARemoteServerRefusesTheActionsOfACentral(): void
    {
        $id = $this->insertActionAccess('ops');
        $this->connection->executeStatement("DELETE FROM informations WHERE `key` = 'isRemote'");
        $this->connection->insert('informations', ['`key`' => 'isRemote', '`value`' => 'yes']);
        $this->login();

        foreach ([['POST', '', self::JSON], ['PATCH', "/{$id}", self::PATCH]] as [$method, $path, $headers]) {
            $body = $this->request($method, self::URI . $path, ['headers' => $headers, 'json' => ['name' => "new-{$this->tag}", 'actions' => ['top_counter', 'host_checks']]])->toArray(false);

            self::assertResponseStatusCodeSame(422, $method);
            self::assertStringContainsString('actions', json_encode($body, \JSON_THROW_ON_ERROR));
        }
        self::assertSame([], $this->storedActions($id));
    }
}
