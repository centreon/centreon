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

final class DeleteResourceAccessProcessorTest extends ResourceAccessApiTestCase
{
    public function testItDeletesAResourceAccessWithItsLinks(): void
    {
        $id = $this->insertResourceAccess('ops');
        $this->target('acl_resources_host_relations', 'host_host_id', $id, $this->insertHost('host'));
        $this->link('acl_res_group_relations', 'acl_res_id', $id, $this->insertGroup('ops'));
        $this->login();

        $this->request('DELETE', self::URI . "/{$id}", ['headers' => self::JSON]);

        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, $this->countRows('acl_resources', ['acl_res_id' => $id]));
        self::assertSame([], $this->storedTargets('acl_resources_host_relations', 'host_host_id', $id));
        self::assertSame(0, $this->countRows('acl_res_group_relations', ['acl_res_id' => $id]));

        foreach (['GET', 'DELETE'] as $method) {
            $this->request($method, self::URI . "/{$id}", ['headers' => self::JSON]);
            self::assertResponseStatusCodeSame(404);
        }
        $this->request('PATCH', self::URI . "/{$id}", ['headers' => self::PATCH, 'json' => ['activated' => true]]);
        self::assertResponseStatusCodeSame(404);
        self::assertSame(1, $this->countRows('log_action', ['object_type' => 'resource access', 'object_id' => $id, 'action_type' => 'd']));
    }
}
