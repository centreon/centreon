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
use Webmozart\Assert\Assert;

final class DuplicateServiceGroupProcessorTest extends ApiTestCase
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

    public function testEachCallMakesOneCopyWithTheFirstFreeSuffixAndEveryValue(): void
    {
        $id = $this->insertRow('servicegroup', ['sg_name' => "web-{$this->tag}", 'sg_alias' => 'Web', 'sg_comment' => 'Front', 'geo_coords' => 'not checked', 'sg_activate' => '1']);
        $this->login();

        $this->duplicateOk($id);
        $this->duplicateOk($id);

        self::assertSame(
            [
                ['sg_name' => "web-{$this->tag}_1", 'sg_alias' => 'Web', 'sg_comment' => 'Front', 'geo_coords' => 'not checked', 'sg_activate' => '1'],
                ['sg_name' => "web-{$this->tag}_2", 'sg_alias' => 'Web', 'sg_comment' => 'Front', 'geo_coords' => 'not checked', 'sg_activate' => '1'],
            ],
            $this->connection->fetchAllAssociative(
                'SELECT sg_name, sg_alias, sg_comment, geo_coords, sg_activate FROM servicegroup WHERE sg_name LIKE ? ORDER BY sg_id',
                ["web-{$this->tag}\\_%"],
            ),
        );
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
    public function testTheCopyHoldsTheServicesAndPairsOfItsSourceAndItsSideEffectsFollow(bool $asAdmin, bool $onCloud): void
    {
        if ($onCloud) {
            $this->forceCloudPlatform();
        }
        $pollerId = $this->insertPoller();
        $hiddenPollerId = $this->insertPoller();
        $hostGroupPollerId = $this->insertPoller();
        $id = $this->insertServiceGroupRow('web');
        $hostId = $this->insertHost('srv', pollerId: $pollerId);
        $hiddenHostId = $this->insertHost('hidden', pollerId: $hiddenPollerId);
        $hostTemplateId = $this->insertHost('tpl', register: '0');
        $serviceId = $this->insertService('HTTP');
        $hiddenServiceId = $this->insertService('Disk');
        $serviceTemplateId = $this->insertService('generic', register: '0');
        $hostGroupId = $this->insertHostGroup('hg');
        $hostGroupServiceId = $this->insertService('Ping');
        $this->connection->insert('hostgroup_relation', ['hostgroup_hg_id' => $hostGroupId, 'host_host_id' => $this->insertHost('member', pollerId: $hostGroupPollerId)]);
        $this->linkServiceGroup($id, $hostId, $serviceId);
        $this->linkServiceGroup($id, $hiddenHostId, $hiddenServiceId);
        $this->linkServiceGroup($id, $hostTemplateId, $serviceTemplateId);
        $this->linkServiceGroup($id, null, $hostGroupServiceId, $hostGroupId);
        $this->linkServiceGroup($id, $hostId, $this->insertService('meta', register: '2'));
        [$ruleId, $datasetId, $filterId] = $this->insertLinkedRule('team', $id);
        $sourceResourceId = $this->insertAclResource();
        $this->connection->insert('acl_resources_sg_relations', ['acl_res_id' => $sourceResourceId, 'sg_id' => $id]);
        $resourceId = $this->insertAclResource();
        $accessGroupId = $this->loginAs($asAdmin, [$id]);
        $sourceResources = $this->aclResourcesOf($id);

        $this->duplicateOk($id);

        $copyId = $this->copyId("web-{$this->tag}_1");
        self::assertSame(
            [[$hostId, $serviceId, null], [$hiddenHostId, $hiddenServiceId, null], [$hostTemplateId, $serviceTemplateId, null]],
            $this->relationRows($copyId),
        );
        self::assertSame(
            $onCloud ? [$datasetId] : $sourceResources,
            $this->aclResourcesOf($copyId),
        );
        self::assertSame($onCloud ? "{$id},{$copyId}" : (string) $id, $this->connection->fetchOne('SELECT resource_ids FROM dataset_filters WHERE id = ?', [$filterId]));
        self::assertSame(['1', '1', '0'], [$this->pollerUpdated($pollerId), $this->pollerUpdated($hiddenPollerId), $this->pollerUpdated($hostGroupPollerId)]);
        $this->assertAclFlagged($asAdmin, $resourceId, $accessGroupId);
        $this->assertLogged($copyId, ['a'], [
            'sg_name' => "web-{$this->tag}_1",
            'sg_hServices' => "{$hostId}-{$serviceId},{$hiddenHostId}-{$hiddenServiceId}",
            'sg_tServices' => "{$hostTemplateId}-{$serviceTemplateId}",
        ] + ($onCloud ? ['resource_access_rules' => (string) $ruleId] : []));
        self::assertSame($sourceResources, $this->aclResourcesOf($id));
        self::assertCount(5, $this->relationRows($id));
    }

    public function testOnCloudACopyOfASourceWithoutRuleKeepsTheAclResourcesOfItsSource(): void
    {
        $this->forceCloudPlatform();
        $id = $this->insertServiceGroupRow('web');
        $this->connection->insert('acl_resources_sg_relations', ['acl_res_id' => $this->insertAclResource(), 'sg_id' => $id]);
        $this->loginAs(false, [$id]);
        $sourceResources = $this->aclResourcesOf($id);
        self::assertNotSame([], $sourceResources);

        $this->duplicateOk($id);

        self::assertSame($sourceResources, $this->aclResourcesOf($this->copyId("web-{$this->tag}_1")));
    }

    public function testOnCloudACopyJoinsTheDatasetOfARuleGrantingEveryServiceGroupAndLeavesItsFilterAsStored(): void
    {
        $this->forceCloudPlatform();
        $id = $this->insertServiceGroupRow('web');
        [, $datasetId, $filterId] = $this->insertLinkedRule('everything', $id);
        $this->connection->update('dataset_filters', ['resource_ids' => ''], ['id' => $filterId]);
        $this->login();

        $this->duplicateOk($id);

        self::assertSame([$datasetId], $this->aclResourcesOf($this->copyId("web-{$this->tag}_1")));
        self::assertSame('', $this->connection->fetchOne('SELECT resource_ids FROM dataset_filters WHERE id = ?', [$filterId]));
    }

    public function testTheCopyHoldsTheRowsTheDetailLeavesOutForLackOfAName(): void
    {
        $id = $this->insertServiceGroupRow('web');
        $namelessHostId = $this->insertRow('host', ['host_name' => '', 'host_register' => '1', 'host_activate' => '1']);
        $namelessHostTemplateId = $this->insertRow('host', ['host_name' => '', 'host_register' => '0', 'host_activate' => '1']);
        $serviceId = $this->insertService('HTTP');
        $serviceTemplateId = $this->insertService('generic', register: '0');
        $this->linkServiceGroup($id, $namelessHostId, $serviceId);
        $this->linkServiceGroup($id, $namelessHostTemplateId, $serviceTemplateId);
        $this->login();

        $this->duplicateOk($id);

        self::assertSame(
            [[$namelessHostId, $serviceId, null], [$namelessHostTemplateId, $serviceTemplateId, null]],
            $this->relationRows($this->copyId("web-{$this->tag}_1")),
        );
    }

    public function testASuffixedNameTakenInAnotherCaseIsSkipped(): void
    {
        $id = $this->insertServiceGroupRow('web');
        $this->insertRow('servicegroup', ['sg_name' => "WEB-{$this->tag}_1", 'sg_activate' => '1']);
        $this->login();

        $this->duplicateOk($id);

        $this->copyId("web-{$this->tag}_2");
        self::assertSame(1, $this->intValue('SELECT COUNT(*) FROM servicegroup WHERE sg_name = ?', ["web-{$this->tag}_1"]));
    }

    public function testTheCopyOfADisabledGroupIsDisabledAndFlagsNoPoller(): void
    {
        $pollerId = $this->insertPoller();
        $id = $this->insertServiceGroupRow('web', activate: '0');
        $this->linkServiceGroup($id, $this->insertHost('srv', pollerId: $pollerId), $this->insertService('HTTP'));
        $this->login();

        $this->duplicateOk($id);

        $copyId = $this->copyId("web-{$this->tag}_1");
        self::assertSame('0', $this->connection->fetchOne('SELECT sg_activate FROM servicegroup WHERE sg_id = ?', [$copyId]));
        self::assertSame('0', $this->pollerUpdated($pollerId));
        $this->assertLogged($copyId, ['a'], ['sg_activate' => '0']);
    }

    public function testEverySuffixTakenIsAConflict(): void
    {
        $id = $this->insertServiceGroupRow('web');
        $this->connection->executeStatement(
            'INSERT INTO servicegroup (sg_name, sg_activate)
                WITH RECURSIVE n (i) AS (SELECT 1 UNION ALL SELECT i + 1 FROM n WHERE i < 999)
                SELECT CONCAT(?, i), ? FROM n',
            ["web-{$this->tag}_", '1'],
        );
        $this->login();

        $response = $this->duplicate($id);

        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString('is already used by a service group', $this->message($response));
        self::assertSame(1000, $this->intValue('SELECT COUNT(*) FROM servicegroup WHERE sg_name LIKE ?', ["web-{$this->tag}%"]));
    }

    public function testANameTooLongOnceSuffixedIsRefused(): void
    {
        $name = mb_substr(str_repeat('n', 199) . $this->tag, -199);
        $id = $this->insertRow('servicegroup', ['sg_name' => $name, 'sg_activate' => '1']);
        $this->login();

        $response = $this->duplicate($id);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('would exceed the maximum length', $this->message($response));
        self::assertSame(1, $this->intValue('SELECT COUNT(*) FROM servicegroup WHERE sg_name LIKE ?', [$name . '%']));
    }

    public function testItRequiresAuthentication(): void
    {
        $id = $this->insertServiceGroupRow('web');

        $this->duplicate($id);

        self::assertResponseStatusCodeSame(401);
        $this->assertNotCopied();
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

        $response = $this->duplicate($id);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to duplicate service groups', $response->toArray(false)['message']);
        $this->assertNotCopied();
    }

    public function testAnUnknownGroupIsNotFound(): void
    {
        $this->login();

        $this->duplicate($this->insertServiceGroupRow('web') + 1000000);
        self::assertResponseStatusCodeSame(404);

        $this->request('POST', self::URI . '/0/_duplicate');
        self::assertResponseStatusCodeSame(404);
        $this->assertNotCopied();
    }

    public function testAGroupOutOfTheUsersScopeIsNotFoundAndNotCopied(): void
    {
        $hiddenId = $this->insertServiceGroupRow('hidden');
        $this->loginAs(false, [$this->insertServiceGroupRow('granted')]);

        $this->duplicate($hiddenId);

        self::assertResponseStatusCodeSame(404);
        $this->assertNotCopied();
    }

    private function duplicate(int $id): ResponseInterface
    {
        return $this->request('POST', self::URI . '/' . $id . '/_duplicate');
    }

    private function duplicateOk(int $id): void
    {
        $response = $this->duplicate($id);
        self::assertResponseStatusCodeSame(204, $response->getContent(false));
        self::assertSame('', $response->getContent(false));
    }

    private function message(ResponseInterface $response): string
    {
        $message = $response->toArray(false)['message'] ?? null;
        Assert::string($message);

        return $message;
    }

    private function copyId(string $name): int
    {
        $id = $this->connection->fetchOne('SELECT sg_id FROM servicegroup WHERE sg_name = ?', [$name]);
        Assert::integerish($id, "no group named {$name}");

        return (int) $id;
    }

    private function assertNotCopied(): void
    {
        self::assertSame(0, $this->intValue('SELECT COUNT(*) FROM servicegroup WHERE sg_name LIKE ?', ["%-{$this->tag}\\_%"]));
    }
}
