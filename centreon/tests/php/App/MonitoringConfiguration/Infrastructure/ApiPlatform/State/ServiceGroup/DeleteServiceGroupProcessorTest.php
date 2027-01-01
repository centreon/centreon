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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\ServiceGroup;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\GrantsServiceGroupTopologyRole;
use Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\ServiceGroupWriteFixtures;
use Tests\App\MonitoringConfiguration\Infrastructure\ServiceGroupFixtures;
use Tests\App\Shared\ApiTestCase;

final class DeleteServiceGroupProcessorTest extends ApiTestCase
{
    use GrantsServiceGroupTopologyRole;
    use ServiceGroupFixtures;
    use ServiceGroupWriteFixtures;
    private const URI = '/api/configuration/service_groups';

    protected function setUp(): void
    {
        parent::setUp();
        $this->connectDatabases();
        $this->tag = Uuid::v4()->toRfc4122();
    }

    protected function tearDown(): void
    {
        $this->restorePlatform();

        parent::tearDown();
    }

    public function testItDeletesEveryDependencyTheGroupWasTheLastParentOfAndKeepsTheOthers(): void
    {
        $id = $this->insertServiceGroupRow('web');
        $otherId = $this->insertServiceGroupRow('db');
        $lastParentIds = [$this->insertDependency('only-a'), $this->insertDependency('only-b')];
        $sharedId = $this->insertDependency('shared');
        foreach ($lastParentIds as $dependencyId) {
            $this->connection->insert('dependency_servicegroupParent_relation', ['dependency_dep_id' => $dependencyId, 'servicegroup_sg_id' => $id]);
        }
        foreach ([$id, $otherId] as $groupId) {
            $this->connection->insert('dependency_servicegroupParent_relation', ['dependency_dep_id' => $sharedId, 'servicegroup_sg_id' => $groupId]);
        }
        $this->login();

        $this->deleteOk($id);

        self::assertSame(
            [$sharedId],
            $this->intColumn('SELECT dep_id FROM dependency WHERE dep_id IN (?, ?, ?)', [...$lastParentIds, $sharedId]),
        );
        self::assertSame([$otherId], $this->intColumn('SELECT servicegroup_sg_id FROM dependency_servicegroupParent_relation WHERE dependency_dep_id = ?', [$sharedId]));
    }

    /**
     * @return iterable<string, array{bool, bool}>
     */
    public static function provideActorsAndPlatforms(): iterable
    {
        yield 'an admin on-premise' => [true, false];

        yield 'a restricted user on-premise' => [false, false];

        yield 'an admin on Cloud' => [true, true];

        yield 'a restricted user on Cloud' => [false, true];
    }

    #[DataProvider('provideActorsAndPlatforms')]
    public function testItDeletesTheGroupWithEveryRowRelatingToItAndItsSideEffectsFollow(bool $asAdmin, bool $onCloud): void
    {
        if ($onCloud) {
            $this->forceCloudPlatform();
        }
        $pollerId = $this->insertPoller();
        $otherPollerId = $this->insertPoller();
        $id = $this->insertServiceGroupRow('web');
        $hostId = $this->insertHost('srv', pollerId: $pollerId);
        $hiddenHostId = $this->insertHost('hidden', pollerId: $pollerId);
        $this->insertHost('other', pollerId: $otherPollerId);
        $serviceId = $this->insertService('HTTP');
        $this->linkServiceGroup($id, $hostId, $serviceId);
        $this->linkServiceGroup($id, $hiddenHostId, $this->insertService('Disk'));
        $this->linkServiceGroup($id, null, $serviceId, $this->insertHostGroup('hg'));
        $this->linkServiceGroup($id, $hostId, $this->insertService('meta', register: '2'));
        $this->linkServiceGroup($id, $this->insertHost('tpl', register: '0'), $this->insertService('generic', register: '0'));
        [, $datasetId, $filterId] = $this->insertLinkedRule('team', $id);
        $resourceId = $this->insertAclResource();
        $accessGroupId = $this->loginAs($asAdmin, [$id]);

        $this->deleteOk($id);

        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM servicegroup WHERE sg_id = ?', [$id]));
        self::assertSame([], $this->relationRows($id));
        self::assertSame([], $this->aclResourcesOf($id));
        self::assertSame(['1', '0'], [$this->pollerUpdated($pollerId), $this->pollerUpdated($otherPollerId)]);
        $this->assertAclFlagged($asAdmin, $resourceId, $accessGroupId);
        $this->assertLogged($id, ['d'], []);
        self::assertSame(1, $this->intValue('SELECT COUNT(*) FROM acl_resources WHERE acl_res_id = ?', [$datasetId]));
        self::assertSame((string) $id, $this->connection->fetchOne('SELECT resource_ids FROM dataset_filters WHERE id = ?', [$filterId]));
    }

    public function testDeletingADisabledGroupFlagsNoPoller(): void
    {
        $pollerId = $this->insertPoller();
        $id = $this->insertServiceGroupRow('web', activate: '0');
        $this->linkServiceGroup($id, $this->insertHost('srv', pollerId: $pollerId), $this->insertService('HTTP'));
        $this->login();

        $this->deleteOk($id);

        self::assertSame('0', $this->pollerUpdated($pollerId));
        $this->assertLogged($id, ['d'], []);
    }

    public function testItRequiresAuthentication(): void
    {
        $id = $this->insertServiceGroupRow('web');

        $this->delete($id);

        self::assertResponseStatusCodeSame(401);
        $this->assertStillThere($id);
    }

    /**
     * @return iterable<string, array{?int}>
     */
    public static function provideForbiddenAccessRights(): iterable
    {
        yield 'no access to the page' => [null];

        yield 'read-only access' => [self::ACL_ACCESS_READ_ONLY];
    }

    #[DataProvider('provideForbiddenAccessRights')]
    public function testItIsForbiddenWithoutWriteAccess(?int $accessRight): void
    {
        $id = $this->insertServiceGroupRow('web');
        $user = $this->loginAsServiceGroupUser($this->connection, $accessRight, $this->tag);
        $this->grantServiceGroups($this->connection, $user['accessGroupId'], [$id], $this->tag);

        $response = $this->delete($id);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to delete service groups', $response->toArray(false)['message']);
        $this->assertStillThere($id);
    }

    public function testAnUnknownGroupIsNotFound(): void
    {
        $this->login();

        $this->delete($this->insertServiceGroupRow('web') + 1000000);
        self::assertResponseStatusCodeSame(404);

        $this->request('DELETE', self::URI . '/0');
        self::assertResponseStatusCodeSame(404);
    }

    public function testAGroupOutOfTheUsersScopeIsNotFoundAndKept(): void
    {
        $hiddenId = $this->insertServiceGroupRow('hidden');
        $this->loginAs(false, [$this->insertServiceGroupRow('granted')]);

        $this->delete($hiddenId);

        self::assertResponseStatusCodeSame(404);
        $this->assertStillThere($hiddenId);
        $this->assertLogged($hiddenId, [], []);
    }

    private function delete(int $id): ResponseInterface
    {
        return $this->request('DELETE', self::URI . '/' . $id);
    }

    private function deleteOk(int $id): void
    {
        $response = $this->delete($id);
        self::assertResponseStatusCodeSame(204, $response->getContent(false));
    }

    private function assertStillThere(int $id): void
    {
        self::assertSame(1, $this->intValue('SELECT COUNT(*) FROM servicegroup WHERE sg_id = ?', [$id]));
    }

    private function insertDependency(string $name): int
    {
        return $this->insertRow('dependency', ['dep_name' => "{$name}-{$this->tag}", 'dep_description' => $name]);
    }
}
