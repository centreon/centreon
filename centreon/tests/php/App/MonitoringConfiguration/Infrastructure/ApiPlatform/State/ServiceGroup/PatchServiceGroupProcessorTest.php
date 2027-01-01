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

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\GrantsServiceGroupTopologyRole;
use Tests\App\MonitoringConfiguration\Infrastructure\ServiceGroupFixtures;
use Tests\App\Shared\ApiTestCase;
use Webmozart\Assert\Assert;

final class PatchServiceGroupProcessorTest extends ApiTestCase
{
    use GrantsServiceGroupTopologyRole;
    use ServiceGroupFixtures;
    private const URI = '/api/configuration/service_groups';
    private const JSON = ['accept' => 'application/json'];
    private const MERGE_PATCH = 'application/merge-patch+json';

    private Connection $realTimeConnection;

    /** @var array{mixed, mixed}|null */
    private ?array $previousCloudPlatformEnv = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connectDatabases();
        $this->tag = Uuid::v4()->toRfc4122();
    }

    protected function tearDown(): void
    {
        if ($this->previousCloudPlatformEnv !== null) {
            [$previousEnv, $previousServer] = $this->previousCloudPlatformEnv;
            if ($previousEnv === null) {
                unset($_ENV['IS_CLOUD_PLATFORM']);
            } else {
                $_ENV['IS_CLOUD_PLATFORM'] = $previousEnv;
            }
            if ($previousServer === null) {
                unset($_SERVER['IS_CLOUD_PLATFORM']);
            } else {
                $_SERVER['IS_CLOUD_PLATFORM'] = $previousServer;
            }
            $this->previousCloudPlatformEnv = null;
        }

        parent::tearDown();
    }

    public function testItChangesTheValuesSentAndLeavesTheOthersAsStored(): void
    {
        $id = $this->insertRow('servicegroup', ['sg_name' => "web-{$this->tag}", 'sg_alias' => 'Web', 'sg_comment' => 'Front', 'geo_coords' => '45.76,4.83', 'sg_activate' => '1']);
        $this->login();

        $this->patchOk($id, ['name' => "  db front {$this->tag} ", 'comment' => null]);

        self::assertSame(
            ['sg_name' => "db_front_{$this->tag}", 'sg_alias' => 'Web', 'sg_comment' => null, 'geo_coords' => '45.76,4.83', 'sg_activate' => '1'],
            $this->connection->fetchAssociative('SELECT sg_name, sg_alias, sg_comment, geo_coords, sg_activate FROM servicegroup WHERE sg_id = ?', [$id]),
        );

        $this->patchOk($id, ['alias' => ' Databases ', 'geo_coords' => '48.8566139,2.3522219', 'comment' => 'Back', 'activated' => false]);

        self::assertSame(
            ['sg_alias' => 'Databases', 'sg_comment' => 'Back', 'geo_coords' => '48.856613,2.352221', 'sg_activate' => '0'],
            $this->connection->fetchAssociative('SELECT sg_alias, sg_comment, geo_coords, sg_activate FROM servicegroup WHERE sg_id = ?', [$id]),
        );

        $this->patchOk($id, ['geo_coords' => null]);

        self::assertNull($this->connection->fetchOne('SELECT geo_coords FROM servicegroup WHERE sg_id = ?', [$id]));
    }

    public function testItRequiresAuthentication(): void
    {
        $id = $this->insertServiceGroupRow('web');

        $this->patch($id, ['alias' => 'x']);

        self::assertResponseStatusCodeSame(401);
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

        $response = $this->patch($id, ['alias' => 'changed']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to update service groups', $response->toArray(false)['message']);
        self::assertSame('web', $this->connection->fetchOne('SELECT sg_alias FROM servicegroup WHERE sg_id = ?', [$id]));
    }

    public function testAPlainJsonBodyIsAnUnsupportedMediaType(): void
    {
        $id = $this->insertServiceGroupRow('web');
        $this->login();

        $this->request('PATCH', self::URI . '/' . $id, ['headers' => ['Content-Type' => 'application/json'], 'json' => ['alias' => 'x']]);

        self::assertResponseStatusCodeSame(415);
    }

    public function testAnUnknownGroupIsNotFound(): void
    {
        $this->login();

        $this->patch($this->insertServiceGroupRow('web') + 1000000, ['alias' => 'x']);
        self::assertResponseStatusCodeSame(404);

        $this->request('PATCH', self::URI . '/0', ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['alias' => 'x']]);
        self::assertResponseStatusCodeSame(404);
    }

    public function testAGroupOutOfTheUsersScopeIsNotFoundAndLeftAlone(): void
    {
        $hiddenId = $this->insertServiceGroupRow('hidden');
        $user = $this->loginAsServiceGroupUser($this->connection, self::ACL_ACCESS_READ_WRITE, $this->tag);
        $this->grantServiceGroups($this->connection, $user['accessGroupId'], [$this->insertServiceGroupRow('granted')], $this->tag);

        $this->patch($hiddenId, ['alias' => 'changed', 'activated' => false]);

        self::assertResponseStatusCodeSame(404);
        self::assertSame(['sg_alias' => 'hidden', 'sg_activate' => '1'], $this->connection->fetchAssociative('SELECT sg_alias, sg_activate FROM servicegroup WHERE sg_id = ?', [$hiddenId]));
    }

    public function testAGroupOutOfTheUsersScopeRenamedToATakenNameIsNotFoundAndKeepsItsName(): void
    {
        // a 409 here would tell the user the name is taken, about a group they cannot see
        $hiddenId = $this->insertServiceGroupRow('hidden');
        $grantedId = $this->insertServiceGroupRow('granted');
        $user = $this->loginAsServiceGroupUser($this->connection, self::ACL_ACCESS_READ_WRITE, $this->tag);
        $this->grantServiceGroups($this->connection, $user['accessGroupId'], [$grantedId], $this->tag);

        $this->patch($hiddenId, ['name' => "granted-{$this->tag}"]);

        self::assertResponseStatusCodeSame(404);
        self::assertSame("hidden-{$this->tag}", $this->connection->fetchOne('SELECT sg_name FROM servicegroup WHERE sg_id = ?', [$hiddenId]));
    }

    public function testRenamingToTheNameOfAnotherGroupIsAConflict(): void
    {
        $id = $this->insertServiceGroupRow('web');
        $this->insertServiceGroupRow('Db_SG');
        $this->login();

        $this->patch($id, ['name' => "db sg-{$this->tag}"]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame("web-{$this->tag}", $this->connection->fetchOne('SELECT sg_name FROM servicegroup WHERE sg_id = ?', [$id]));
    }

    public function testAnUnknownGroupRenamedToATakenNameIsNotFound(): void
    {
        $this->insertServiceGroupRow('db');
        $this->login();

        $this->patch($this->insertServiceGroupRow('web') + 1000000, ['name' => "db-{$this->tag}"]);

        self::assertResponseStatusCodeSame(404);
    }

    public function testRenamingToItsOwnNameInAnotherCaseIsAccepted(): void
    {
        $id = $this->insertServiceGroupRow('Web_SG');
        $this->login();

        $this->patchOk($id, ['name' => "web sg-{$this->tag}"]);

        self::assertSame("web_sg-{$this->tag}", $this->connection->fetchOne('SELECT sg_name FROM servicegroup WHERE sg_id = ?', [$id]));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideInvalidValues(): iterable
    {
        yield 'a null name' => [['name' => null], 'name'];

        yield 'a blank name' => [['name' => '  '], 'name'];

        yield 'a name over 200 characters' => [['name' => str_repeat('n', 201)], 'name'];

        yield 'a null alias' => [['alias' => null], 'alias'];

        yield 'an alias with a control character' => [['alias' => "a\tb"], 'alias'];

        yield 'a null status' => [['activated' => null], 'activated'];

        yield 'coordinates out of range' => [['geo_coords' => '91,0'], 'geo_coords'];

        yield 'a comment over 65535 bytes' => [['comment' => str_repeat('é', 32768)], 'comment'];

        yield 'a null list of services' => [['service_ids' => null], 'service_ids'];

        // the type error of a list of objects names no field
        yield 'a null list of template pairs' => [['service_templates_to_add' => null], ''];

        yield 'services replaced and added' => [['service_ids' => [], 'service_ids_to_add' => []], 'service_ids_to_add'];

        yield 'template pairs added and removed' => [['service_templates_to_add' => [], 'service_templates_to_remove' => []], 'service_templates_to_remove'];
    }

    /**
     * @param array<string, mixed> $body
     */
    #[DataProvider('provideInvalidValues')]
    public function testAnInvalidValueIsRefusedOnItsFieldAndNothingChanges(array $body, string $field): void
    {
        $id = $this->insertServiceGroupRow('web');
        $this->login();

        $response = $this->patch($id, $body + ['alias' => 'changed']);

        self::assertResponseStatusCodeSame(422);
        $this->assertRefusedOn($field, $response);
        self::assertSame('web', $this->connection->fetchOne('SELECT sg_alias FROM servicegroup WHERE sg_id = ?', [$id]));
    }

    public function testAReplacementOfTheServicesOnlyTouchesWhatTheUserSees(): void
    {
        $id = $this->insertServiceGroupRow('web');
        $hostId = $this->insertHost('srv');
        $hiddenHostId = $this->insertHost('hidden');
        $namelessHostId = $this->insertRow('host', ['host_name' => '', 'host_register' => '1', 'host_activate' => '1']);
        $leavingId = $this->insertService('leaving');
        $hiddenId = $this->insertService('hidden');
        $joiningId = $this->insertService('joining');
        $metaId = $this->insertService('meta', register: '2');
        $hostGroupId = $this->insertHostGroup('hg');
        $hostTemplateId = $this->insertHost('tpl', register: '0');
        $serviceTemplateId = $this->insertService('generic', register: '0');
        foreach ([[$hostId, $leavingId], [$hiddenHostId, $hiddenId], [$hostId, $joiningId], [$namelessHostId, $leavingId]] as [$host, $service]) {
            $this->linkHostService($host, $service);
        }
        $this->linkServiceGroup($id, $hostId, $leavingId);
        $this->linkServiceGroup($id, $hiddenHostId, $hiddenId);
        $this->linkServiceGroup($id, $namelessHostId, $leavingId);
        $this->linkServiceGroup($id, null, $leavingId, $hostGroupId);
        $this->linkServiceGroup($id, $hostId, $metaId);
        $this->linkServiceGroup($id, $hostTemplateId, $serviceTemplateId);
        $user = $this->loginAsServiceGroupUser($this->connection, self::ACL_ACCESS_READ_WRITE, $this->tag);
        $this->grantServiceGroups($this->connection, $user['accessGroupId'], [$id], $this->tag);
        $this->grantPair($user['accessGroupId'], $hostId, $leavingId);
        $this->grantPair($user['accessGroupId'], $hostId, $joiningId);
        $this->grantPair($user['accessGroupId'], $namelessHostId, $leavingId);

        $this->patchOk($id, ['service_ids' => [$joiningId]]);

        self::assertEquals(
            [
                [$hostId, $joiningId, null],
                [$hostId, $metaId, null],
                [$hiddenHostId, $hiddenId, null],
                [$namelessHostId, $leavingId, null],
                [$hostTemplateId, $serviceTemplateId, null],
                [null, $leavingId, $hostGroupId],
            ],
            $this->relationRows($id),
        );
    }

    public function testAServiceAlsoLinkedToAHostGroupIsAddedOnItsLowestDirectHost(): void
    {
        $id = $this->insertServiceGroupRow('web');
        $lowHostId = $this->insertHost('low');
        $highHostId = $this->insertHost('high');
        $serviceId = $this->insertService('HTTP');
        $this->linkHostService($highHostId, $serviceId);
        $this->linkHostService($lowHostId, $serviceId);
        $this->linkHostService(null, $serviceId, $this->insertHostGroup('hg'));
        $this->login();

        $this->patchOk($id, ['service_ids_to_add' => [$serviceId]]);

        self::assertEquals([[$lowHostId, $serviceId, null]], $this->relationRows($id));
    }

    public function testAServiceTheSelectorDoesNotOfferOrTheUserDoesNotSeeInTheGroupIsRefused(): void
    {
        $id = $this->insertServiceGroupRow('web');
        $hostId = $this->insertHost('srv');
        $visibleId = $this->insertService('HTTP');
        $hiddenId = $this->insertService('Disk');
        $this->linkHostService($hostId, $visibleId);
        $this->linkHostService($hostId, $hiddenId);
        $this->linkServiceGroup($id, $hostId, $hiddenId);
        $user = $this->loginAsServiceGroupUser($this->connection, self::ACL_ACCESS_READ_WRITE, $this->tag);
        $this->grantServiceGroups($this->connection, $user['accessGroupId'], [$id], $this->tag);
        $this->grantPair($user['accessGroupId'], $hostId, $visibleId);

        $this->assertRefusedOn('service_ids_to_add', $this->patch($id, ['service_ids_to_add' => [$visibleId, $hiddenId]]));
        self::assertResponseStatusCodeSame(422);
        $this->assertRefusedOn('service_ids_to_remove', $this->patch($id, ['service_ids_to_remove' => [$hiddenId]]));
        self::assertResponseStatusCodeSame(422);
        self::assertEquals([[$hostId, $hiddenId, null]], $this->relationRows($id));
    }

    public function testRemovingAServiceTheUserSeesButTheGroupDoesNotHoldIsRefused(): void
    {
        $id = $this->insertServiceGroupRow('web');
        $hostId = $this->insertHost('srv');
        $linkedId = $this->insertService('HTTP');
        $otherId = $this->insertService('Disk');
        $this->linkHostService($hostId, $linkedId);
        $this->linkHostService($hostId, $otherId);
        $this->linkServiceGroup($id, $hostId, $linkedId);
        $this->login();

        $response = $this->patch($id, ['service_ids_to_remove' => [$otherId]]);

        self::assertResponseStatusCodeSame(422);
        $this->assertRefusedOn('service_ids_to_remove', $response);
        $message = $response->toArray(false)['message'] ?? null;
        self::assertIsString($message);
        self::assertStringContainsString('One or more services are not in the service group.', $message);
        self::assertEquals([[$hostId, $linkedId, null]], $this->relationRows($id));
    }

    public function testAServiceTheGroupShowsIsKeptWhenSentAgainThoughItLostItsHostLink(): void
    {
        $id = $this->insertServiceGroupRow('web');
        $hostId = $this->insertHost('srv');
        $unlinkedId = $this->insertService('HTTP');
        $offeredId = $this->insertService('Disk');
        $this->linkHostService($hostId, $offeredId);
        $this->linkServiceGroup($id, $hostId, $unlinkedId);
        $this->login();

        $this->patchOk($id, ['service_ids' => [$unlinkedId, $offeredId]]);
        $this->patchOk($id, ['service_ids_to_add' => [$unlinkedId]]);

        self::assertEquals([[$hostId, $unlinkedId, null], [$hostId, $offeredId, null]], $this->relationRows($id));
    }

    public function testTheTemplatePairsKeepALinkedPairNoLongerOfferedAndRefuseAnUnknownOne(): void
    {
        $id = $this->insertServiceGroupRow('web');
        $hostTemplateId = $this->insertHost('tpl', register: '0');
        $unlinkedTemplateId = $this->insertService('unlinked', register: '0');
        $offeredTemplateId = $this->insertService('offered', register: '0');
        $this->linkHostService($hostTemplateId, $offeredTemplateId);
        $this->linkServiceGroup($id, $hostTemplateId, $unlinkedTemplateId);
        $this->login();

        $this->patchOk($id, ['service_templates' => [
            ['host_template_id' => $hostTemplateId, 'service_template_id' => $unlinkedTemplateId],
            ['host_template_id' => $hostTemplateId, 'service_template_id' => $offeredTemplateId],
        ]]);
        self::assertEquals([[$hostTemplateId, $unlinkedTemplateId, null], [$hostTemplateId, $offeredTemplateId, null]], $this->relationRows($id));

        $response = $this->patch($id, ['service_templates_to_add' => [['host_template_id' => $hostTemplateId, 'service_template_id' => $this->insertService('other', register: '0')]]]);
        self::assertResponseStatusCodeSame(422);
        $this->assertRefusedOn('service_templates_to_add', $response);

        $this->patchOk($id, ['service_templates_to_remove' => [['host_template_id' => $hostTemplateId, 'service_template_id' => $unlinkedTemplateId]]]);
        self::assertEquals([[$hostTemplateId, $offeredTemplateId, null]], $this->relationRows($id));

        $response = $this->patch($id, ['service_templates_to_remove' => [['host_template_id' => $hostTemplateId, 'service_template_id' => $unlinkedTemplateId]]]);
        self::assertResponseStatusCodeSame(422);
        $this->assertRefusedOn('service_templates_to_remove', $response);
    }

    public function testAPairOnANamelessHostTemplateIsKeptByAPairReplace(): void
    {
        $id = $this->insertServiceGroupRow('web');
        $hostTemplateId = $this->insertHost('tpl', register: '0');
        $namelessTemplateId = $this->insertRow('host', ['host_name' => '', 'host_register' => '0', 'host_activate' => '1']);
        $serviceTemplateId = $this->insertService('generic', register: '0');
        $this->linkServiceGroup($id, $hostTemplateId, $serviceTemplateId);
        $this->linkServiceGroup($id, $namelessTemplateId, $serviceTemplateId);
        $this->login();

        $this->patchOk($id, ['service_templates' => [['host_template_id' => $hostTemplateId, 'service_template_id' => $serviceTemplateId]]]);

        self::assertEquals([[$hostTemplateId, $serviceTemplateId, null], [$namelessTemplateId, $serviceTemplateId, null]], $this->relationRows($id));
    }

    public function testOnPremiseAnAdminUpdateFlagsThePollersLeftAndJoinedEveryAclResourceAndIsLogged(): void
    {
        $leftPollerId = $this->insertPoller();
        $joinedPollerId = $this->insertPoller();
        $otherPollerId = $this->insertPoller();
        $id = $this->insertServiceGroupRow('web');
        $leftHostId = $this->insertHost('left', pollerId: $leftPollerId);
        $joinedHostId = $this->insertHost('joined', pollerId: $joinedPollerId);
        $this->insertHost('other', pollerId: $otherPollerId);
        $leavingId = $this->insertService('leaving');
        $joiningId = $this->insertService('joining');
        $this->linkHostService($leftHostId, $leavingId);
        $this->linkHostService($joinedHostId, $joiningId);
        $this->linkServiceGroup($id, $leftHostId, $leavingId);
        $resourceId = $this->insertAclResource();
        $this->login();

        $this->patchOk($id, ['service_ids' => [$joiningId]]);

        self::assertSame(['1', '1', '0'], [$this->pollerUpdated($leftPollerId), $this->pollerUpdated($joinedPollerId), $this->pollerUpdated($otherPollerId)]);
        self::assertSame(1, $this->intValue('SELECT changed FROM acl_resources WHERE acl_res_id = ?', [$resourceId]));
        $this->assertLogged($id, ['c'], ['sg_name' => "web-{$this->tag}", 'sg_hServices' => "{$joinedHostId}-{$joiningId}"]);
    }

    public function testAnUpdateOfADisabledGroupFlagsNoPoller(): void
    {
        $pollerId = $this->insertPoller();
        $id = $this->insertServiceGroupRow('web', activate: '0');
        $serviceId = $this->insertService('HTTP');
        $this->linkServiceGroup($id, $this->insertHost('srv', pollerId: $pollerId), $serviceId);
        $this->login();

        $this->patchOk($id, ['alias' => 'changed']);

        self::assertSame('0', $this->pollerUpdated($pollerId));
    }

    public function testDisablingWithAnotherKeyFlagsThePollersOfAGroupAlreadyDisabled(): void
    {
        $pollerId = $this->insertPoller();
        $id = $this->insertServiceGroupRow('web', activate: '0');
        $serviceId = $this->insertService('HTTP');
        $this->linkServiceGroup($id, $this->insertHost('srv', pollerId: $pollerId), $serviceId);
        $this->login();

        $this->patchOk($id, ['alias' => 'changed', 'activated' => false]);

        self::assertSame('1', $this->pollerUpdated($pollerId));
        $this->assertLogged($id, ['c'], ['sg_alias' => 'changed', 'sg_activate' => '0']);
    }

    public function testAKeyLeftOutLeavesAnEmptyStoredValueAsStored(): void
    {
        $id = $this->insertRow('servicegroup', ['sg_name' => "web-{$this->tag}", 'sg_alias' => '', 'sg_comment' => '', 'geo_coords' => '', 'sg_activate' => '1']);
        $this->login();

        $this->patchOk($id, ['activated' => false]);
        $this->patchOk($id, ['name' => "db-{$this->tag}"]);

        self::assertSame(
            ['sg_name' => "db-{$this->tag}", 'sg_alias' => '', 'sg_comment' => '', 'geo_coords' => '', 'sg_activate' => '0'],
            $this->connection->fetchAssociative('SELECT sg_name, sg_alias, sg_comment, geo_coords, sg_activate FROM servicegroup WHERE sg_id = ?', [$id]),
        );
    }

    public function testOnPremiseARestrictedUserUpdateFlagsTheirGroupsTheResourcesHoldingTheGroupAndThePollersAndIsLogged(): void
    {
        $pollerId = $this->insertPoller();
        $id = $this->insertServiceGroupRow('web');
        $hostId = $this->insertHost('srv', pollerId: $pollerId);
        $serviceId = $this->insertService('HTTP');
        $this->linkServiceGroup($id, $hostId, $serviceId);
        $otherResourceId = $this->insertAclResource();
        // a resource of another Access Group holding the group: that group must lose or gain what the update moved
        $holdingResourceId = $this->insertAclResource();
        $this->connection->insert('acl_resources_sg_relations', ['acl_res_id' => $holdingResourceId, 'sg_id' => $id]);
        $user = $this->loginAsServiceGroupUser($this->connection, self::ACL_ACCESS_READ_WRITE, $this->tag);
        $this->grantServiceGroups($this->connection, $user['accessGroupId'], [$id], $this->tag);
        $this->connection->update('acl_groups', ['acl_group_changed' => 0], ['acl_group_id' => $user['accessGroupId']]);

        $this->patchOk($id, ['alias' => 'changed']);

        self::assertSame(1, $this->intValue('SELECT acl_group_changed FROM acl_groups WHERE acl_group_id = ?', [$user['accessGroupId']]));
        self::assertSame(0, $this->intValue('SELECT changed FROM acl_resources WHERE acl_res_id = ?', [$otherResourceId]));
        self::assertSame(1, $this->intValue('SELECT changed FROM acl_resources WHERE acl_res_id = ?', [$holdingResourceId]));
        self::assertSame('1', $this->pollerUpdated($pollerId));
        $this->assertLogged($id, ['c'], ['sg_alias' => 'changed', 'sg_hServices' => "{$hostId}-{$serviceId}"]);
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
    public function testTheStatusAloneDisablesThenEnablesTheGroupWithItsSideEffects(bool $asAdmin, bool $onCloud): void
    {
        if ($onCloud) {
            $this->forceCloudPlatform();
        }
        $pollerId = $this->insertPoller();
        $id = $this->insertServiceGroupRow('web');
        $serviceId = $this->insertService('HTTP');
        $this->linkServiceGroup($id, $this->insertHost('srv', pollerId: $pollerId), $serviceId);
        $resourceId = $this->insertAclResource();
        $accessGroupId = $this->loginAs($asAdmin, [$id]);
        $links = $this->intColumn('SELECT acl_res_id FROM acl_resources_sg_relations WHERE sg_id = ? ORDER BY acl_res_id', [$id]);

        $this->patchOk($id, ['activated' => false]);

        self::assertSame('0', $this->connection->fetchOne('SELECT sg_activate FROM servicegroup WHERE sg_id = ?', [$id]));
        self::assertSame('1', $this->pollerUpdated($pollerId));
        $this->assertAclFlagged($asAdmin, $resourceId, $accessGroupId);
        $this->resetFlags($pollerId, $resourceId, $accessGroupId);

        // already disabled: nothing is written, flagged or logged
        $this->patchOk($id, ['activated' => false]);

        self::assertSame('0', $this->pollerUpdated($pollerId));
        $this->assertAclNotFlagged($resourceId, $accessGroupId);

        $this->patchOk($id, ['activated' => true]);

        self::assertSame('1', $this->connection->fetchOne('SELECT sg_activate FROM servicegroup WHERE sg_id = ?', [$id]));
        self::assertSame('1', $this->pollerUpdated($pollerId));
        $this->assertAclFlagged($asAdmin, $resourceId, $accessGroupId);
        $this->assertLogged($id, ['disable', 'enable'], []);
        self::assertSame($links, $this->intColumn('SELECT acl_res_id FROM acl_resources_sg_relations WHERE sg_id = ? ORDER BY acl_res_id', [$id]));
    }

    public function testOnPremiseTheRulesAreIgnored(): void
    {
        $id = $this->insertServiceGroupRow('web');
        $this->login();

        $this->patchOk($id, [
            'resource_access_rule_ids' => ['x'],
            'resource_access_rule_ids_to_add' => null,
            'resource_access_rule_ids_to_remove' => [0],
            'alias' => 'changed',
        ]);

        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM acl_resources_sg_relations WHERE sg_id = ?', [$id]));
        $this->assertLogged($id, ['c'], ['sg_alias' => 'changed']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideInvalidRuleKeys(): iterable
    {
        yield 'a null list' => [['resource_access_rule_ids' => null], 'resource_access_rule_ids'];

        yield 'replaced and removed' => [['resource_access_rule_ids' => [], 'resource_access_rule_ids_to_remove' => []], 'resource_access_rule_ids_to_remove'];
    }

    /**
     * @param array<string, mixed> $body
     */
    #[DataProvider('provideInvalidRuleKeys')]
    public function testOnCloudAnInvalidRuleKeyIsRefusedOnItsField(array $body, string $field): void
    {
        $this->forceCloudPlatform();
        $id = $this->insertServiceGroupRow('web');
        $this->login();

        $response = $this->patch($id, $body);

        self::assertResponseStatusCodeSame(422);
        $this->assertRefusedOn($field, $response);
    }

    public function testOnCloudAnAdminReplacesTheRulesThroughTheirDatasetsAndTheSideEffectsFollow(): void
    {
        $this->forceCloudPlatform();
        $pollerId = $this->insertPoller();
        $id = $this->insertServiceGroupRow('web');
        $serviceId = $this->insertService('HTTP');
        $hostId = $this->insertHost('srv', pollerId: $pollerId);
        $this->linkServiceGroup($id, $hostId, $serviceId);
        $leavingRuleId = $this->insertRule('leaving');
        $leavingDatasetId = $this->insertDataset($leavingRuleId, 'dataset_for_rule_x_1');
        $this->insertFilter($leavingDatasetId, $leavingRuleId, (string) $id);
        $this->connection->insert('acl_resources_sg_relations', ['acl_res_id' => $leavingDatasetId, 'sg_id' => $id]);
        $joiningRuleId = $this->insertRule('joining');
        $joiningDatasetId = $this->insertDataset($joiningRuleId, 'dataset_for_rule_y_1');
        $joiningFilterId = $this->insertFilter($joiningDatasetId, $joiningRuleId, '7');
        $this->connection->update('acl_groups', ['acl_group_changed' => 0], ['acl_group_id' => $leavingRuleId]);
        $this->login();

        $this->patchOk($id, ['resource_access_rule_ids' => [$joiningRuleId]]);

        self::assertSame([$joiningDatasetId], $this->intColumn('SELECT acl_res_id FROM acl_resources_sg_relations WHERE sg_id = ?', [$id]));
        self::assertSame("7,{$id}", $this->connection->fetchOne('SELECT resource_ids FROM dataset_filters WHERE id = ?', [$joiningFilterId]));
        self::assertSame([['id' => $joiningRuleId, 'name' => "joining-{$this->tag}"]], $this->detail($id)['resource_access_rules']);
        self::assertSame('1', $this->pollerUpdated($pollerId));
        // The leaving rule's filter listed the group alone: its dataset is deleted and the rule flagged in its place.
        self::assertSame([], $this->intColumn('SELECT acl_res_id FROM acl_resources WHERE acl_res_id = ?', [$leavingDatasetId]));
        self::assertSame(1, $this->intValue('SELECT acl_group_changed FROM acl_groups WHERE acl_group_id = ?', [$leavingRuleId]));
        self::assertSame(1, $this->intValue('SELECT changed FROM acl_resources WHERE acl_res_id = ?', [$joiningDatasetId]));
        $this->assertLogged($id, ['c'], ['resource_access_rules' => (string) $joiningRuleId]);
    }

    public function testOnCloudAChangeWithoutRuleKeyOrOfTheStatusLeavesTheDatasetsAlone(): void
    {
        $this->forceCloudPlatform();
        $id = $this->insertServiceGroupRow('web');
        $ruleId = $this->insertRule('team');
        $datasetId = $this->insertDataset($ruleId, 'dataset_for_rule_x_1');
        $filterId = $this->insertFilter($datasetId, $ruleId, '');
        $otherDatasetId = $this->insertDataset($ruleId, 'dataset_for_rule_x_2');
        $this->connection->insert('acl_resources_sg_relations', ['acl_res_id' => $datasetId, 'sg_id' => $id]);
        $this->login();

        $this->patchOk($id, ['alias' => 'changed']);
        $this->patchOk($id, ['activated' => false]);
        $this->patchOk($id, ['activated' => true]);

        self::assertSame([$datasetId], $this->intColumn('SELECT acl_res_id FROM acl_resources_sg_relations WHERE sg_id = ?', [$id]));
        self::assertSame('', $this->connection->fetchOne('SELECT resource_ids FROM dataset_filters WHERE id = ?', [$filterId]));
        self::assertSame(0, $this->intValue('SELECT COUNT(*) FROM dataset_filters WHERE acl_resource_id = ?', [$otherDatasetId]));
        $this->assertLogged($id, ['c', 'disable', 'enable'], []);
        self::assertSame((string) $ruleId, $this->loggedDetails($id, 'c')['resource_access_rules'] ?? null);
    }

    public function testOnCloudARuleGrantingAllServiceGroupsCannotBeRemovedFromOne(): void
    {
        $this->forceCloudPlatform();
        $id = $this->insertServiceGroupRow('web');
        $teamRuleId = $this->insertRule('team');
        $teamDatasetId = $this->insertDataset($teamRuleId, 'dataset_for_rule_x_1');
        $this->connection->insert('acl_resources_sg_relations', ['acl_res_id' => $teamDatasetId, 'sg_id' => $id]);
        $allGroupsRuleId = $this->insertRule('all-groups');
        $allGroupsDatasetId = $this->insertDataset($allGroupsRuleId, 'dataset_for_rule_y_1', allServiceGroups: true);
        $this->connection->insert('acl_resources_sg_relations', ['acl_res_id' => $allGroupsDatasetId, 'sg_id' => $id]);
        $this->login();

        $response = $this->patch($id, ['resource_access_rule_ids_to_remove' => [$allGroupsRuleId]]);

        self::assertResponseStatusCodeSame(422);
        $this->assertRefusedOn('resource_access_rule_ids_to_remove', $response);
        self::assertSame(
            [min($teamDatasetId, $allGroupsDatasetId), max($teamDatasetId, $allGroupsDatasetId)],
            $this->intColumn('SELECT acl_res_id FROM acl_resources_sg_relations WHERE sg_id = ? ORDER BY acl_res_id', [$id]),
        );
    }

    public function testOnCloudTheLastRuleCannotBeRemoved(): void
    {
        $this->forceCloudPlatform();
        $id = $this->insertServiceGroupRow('web');
        $ruleId = $this->insertRule('team');
        $datasetId = $this->insertDataset($ruleId, 'dataset_for_rule_x_1');
        $this->connection->insert('acl_resources_sg_relations', ['acl_res_id' => $datasetId, 'sg_id' => $id]);
        $this->login();

        $response = $this->patch($id, ['resource_access_rule_ids_to_remove' => [$ruleId]]);

        self::assertResponseStatusCodeSame(422);
        $this->assertRefusedOn('resource_access_rule_ids_to_remove', $response);
        self::assertSame([$datasetId], $this->intColumn('SELECT acl_res_id FROM acl_resources_sg_relations WHERE sg_id = ?', [$id]));
    }

    public function testOnCloudReplacingTheRulesWithNoneIsRefused(): void
    {
        $this->forceCloudPlatform();
        $id = $this->insertServiceGroupRow('web');
        [, $datasetId] = $this->insertLinkedRule('team', $id);
        $this->login();

        $response = $this->patch($id, ['resource_access_rule_ids' => []]);

        self::assertResponseStatusCodeSame(422);
        $this->assertRefusedOn('resource_access_rule_ids', $response);
        self::assertSame([$datasetId], $this->intColumn('SELECT acl_res_id FROM acl_resources_sg_relations WHERE sg_id = ?', [$id]));
    }

    public function testOnCloudARestrictedUserReplacementKeepsTheRulesTheyAreNotAMemberOf(): void
    {
        $this->forceCloudPlatform();
        $pollerId = $this->insertPoller();
        $id = $this->insertServiceGroupRow('web');
        $this->linkServiceGroup($id, $this->insertHost('srv', pollerId: $pollerId), $this->insertService('HTTP'));
        [$memberRuleId, $memberDatasetId] = $this->insertLinkedRule('member', $id);
        [$otherRuleId, $otherDatasetId] = $this->insertLinkedRule('other', $id);
        $joiningRuleId = $this->insertRule('joining');
        $user = $this->loginAsServiceGroupUser($this->connection, self::ACL_ACCESS_READ_WRITE, $this->tag);
        $this->grantServiceGroups($this->connection, $user['accessGroupId'], [$id], $this->tag);
        foreach ([$memberRuleId, $joiningRuleId] as $ruleId) {
            $this->connection->insert('acl_group_contacts_relations', ['acl_group_id' => $ruleId, 'contact_contact_id' => $user['contactId']]);
        }
        $this->connection->update('acl_groups', ['acl_group_changed' => 0], ['acl_group_id' => $user['accessGroupId']]);

        $this->patchOk($id, ['resource_access_rule_ids' => [$joiningRuleId]]);

        $joiningDatasetId = $this->intValue('SELECT acl_res_id FROM acl_res_group_relations WHERE acl_group_id = ?', [$joiningRuleId]);
        self::assertSame(
            [$otherDatasetId, $joiningDatasetId],
            $this->intColumn('SELECT acl_res_id FROM acl_resources_sg_relations WHERE sg_id = ? ORDER BY acl_res_id', [$id]),
        );
        self::assertNotContains($memberDatasetId, $this->intColumn('SELECT acl_res_id FROM acl_resources_sg_relations WHERE sg_id = ?', [$id]));
        self::assertSame(1, $this->intValue('SELECT acl_group_changed FROM acl_groups WHERE acl_group_id = ?', [$user['accessGroupId']]));
        self::assertSame('1', $this->pollerUpdated($pollerId));
        $this->assertLogged($id, ['c'], ['resource_access_rules' => "{$joiningRuleId},{$otherRuleId}"]);
    }

    /**
     * @return iterable<string, array{'resource_access_rule_ids'|'resource_access_rule_ids_to_add'|'resource_access_rule_ids_to_remove'}>
     */
    public static function provideRuleKeys(): iterable
    {
        yield 'replace' => ['resource_access_rule_ids'];

        yield 'add' => ['resource_access_rule_ids_to_add'];

        yield 'remove' => ['resource_access_rule_ids_to_remove'];
    }

    /**
     * @param 'resource_access_rule_ids'|'resource_access_rule_ids_to_add'|'resource_access_rule_ids_to_remove' $key
     */
    #[DataProvider('provideRuleKeys')]
    public function testOnCloudARestrictedUserCannotTouchARuleTheyAreNotAMemberOf(string $key): void
    {
        $this->forceCloudPlatform();
        $id = $this->insertServiceGroupRow('web');
        [$memberRuleId, $memberDatasetId] = $this->insertLinkedRule('member', $id);
        [$otherRuleId, $otherDatasetId] = $this->insertLinkedRule('other', $id);
        $user = $this->loginAsServiceGroupUser($this->connection, self::ACL_ACCESS_READ_WRITE, $this->tag);
        $this->grantServiceGroups($this->connection, $user['accessGroupId'], [$id], $this->tag);
        $this->connection->insert('acl_group_contacts_relations', ['acl_group_id' => $memberRuleId, 'contact_contact_id' => $user['contactId']]);
        $links = $this->intColumn('SELECT acl_res_id FROM acl_resources_sg_relations WHERE sg_id = ? ORDER BY acl_res_id', [$id]);

        $response = $this->patch($id, [$key => $key === 'resource_access_rule_ids' ? [$memberRuleId, $otherRuleId] : [$otherRuleId]]);

        self::assertResponseStatusCodeSame(422);
        $this->assertRefusedOn($key, $response);
        self::assertSame($links, $this->intColumn('SELECT acl_res_id FROM acl_resources_sg_relations WHERE sg_id = ? ORDER BY acl_res_id', [$id]));
        self::assertContains($memberDatasetId, $links);
        self::assertContains($otherDatasetId, $links);
        self::assertFalse($this->realTimeConnection->fetchOne("SELECT 1 FROM log_action WHERE object_type = 'servicegroup' AND object_id = ?", [$id]));
    }

    public function testOnCloudAUserAllowedToManageTheRulesRemovesOneTheyAreNotAMemberOf(): void
    {
        $this->forceCloudPlatform();
        $id = $this->insertServiceGroupRow('web');
        [, $memberDatasetId] = $this->insertLinkedRule('member', $id);
        [$otherRuleId] = $this->insertLinkedRule('other', $id);
        $user = $this->loginAsServiceGroupUser($this->connection, self::ACL_ACCESS_READ_WRITE, $this->tag);
        $this->grantServiceGroups($this->connection, $user['accessGroupId'], [$id], $this->tag);
        $this->grantResourceAccessManagementPage($this->connection, $user['accessGroupId'], $this->tag);

        $this->patchOk($id, ['resource_access_rule_ids_to_remove' => [$otherRuleId]]);

        self::assertSame([$memberDatasetId], $this->intColumn('SELECT acl_res_id FROM acl_resources_sg_relations WHERE sg_id = ?', [$id]));
    }

    /**
     * @param list<int> $serviceGroupIds granted to a restricted user
     * @return int|null the user's Access Group, null for an admin
     */
    private function loginAs(bool $asAdmin, array $serviceGroupIds): ?int
    {
        if ($asAdmin) {
            $this->login();

            return null;
        }

        $user = $this->loginAsServiceGroupUser($this->connection, self::ACL_ACCESS_READ_WRITE, $this->tag);
        $this->grantServiceGroups($this->connection, $user['accessGroupId'], $serviceGroupIds, $this->tag);
        $this->connection->update('acl_groups', ['acl_group_changed' => 0], ['acl_group_id' => $user['accessGroupId']]);

        return $user['accessGroupId'];
    }

    private function assertAclFlagged(bool $asAdmin, int $resourceId, ?int $accessGroupId): void
    {
        if ($asAdmin) {
            self::assertSame(1, $this->intValue('SELECT changed FROM acl_resources WHERE acl_res_id = ?', [$resourceId]));

            return;
        }

        Assert::integer($accessGroupId);
        self::assertSame(1, $this->intValue('SELECT acl_group_changed FROM acl_groups WHERE acl_group_id = ?', [$accessGroupId]));
        self::assertSame(0, $this->intValue('SELECT changed FROM acl_resources WHERE acl_res_id = ?', [$resourceId]));
    }

    private function assertAclNotFlagged(int $resourceId, ?int $accessGroupId): void
    {
        self::assertSame(0, $this->intValue('SELECT changed FROM acl_resources WHERE acl_res_id = ?', [$resourceId]));
        if ($accessGroupId !== null) {
            self::assertSame(0, $this->intValue('SELECT acl_group_changed FROM acl_groups WHERE acl_group_id = ?', [$accessGroupId]));
        }
    }

    private function resetFlags(int $pollerId, int $resourceId, ?int $accessGroupId): void
    {
        $this->connection->update('nagios_server', ['updated' => '0'], ['id' => $pollerId]);
        $this->connection->update('acl_resources', ['changed' => 0], ['acl_res_id' => $resourceId]);
        if ($accessGroupId !== null) {
            $this->connection->update('acl_groups', ['acl_group_changed' => 0], ['acl_group_id' => $accessGroupId]);
        }
    }

    /**
     * Rebuilds the kernel with the Cloud flag set, before anything is written: every service reads it at build time.
     */
    private function forceCloudPlatform(): void
    {
        $this->previousCloudPlatformEnv = [$_ENV['IS_CLOUD_PLATFORM'] ?? null, $_SERVER['IS_CLOUD_PLATFORM'] ?? null];
        $_ENV['IS_CLOUD_PLATFORM'] = $_SERVER['IS_CLOUD_PLATFORM'] = '1';

        $kernel = self::$kernel;
        Assert::notNull($kernel);
        $kernel->shutdown();
        $kernel->boot();
        $this->connectDatabases();
    }

    private function connectDatabases(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        /** @var Connection $realTimeConnection */
        $realTimeConnection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $this->realTimeConnection = $realTimeConnection;
    }

    /**
     * @param array<string, mixed> $body
     */
    private function patch(int $id, array $body): ResponseInterface
    {
        return $this->request('PATCH', self::URI . '/' . $id, ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => $body]);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function patchOk(int $id, array $body): void
    {
        $response = $this->patch($id, $body);
        self::assertResponseStatusCodeSame(204, $response->getContent(false));
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(int $id): array
    {
        $detail = $this->request('GET', self::URI . '/' . $id, ['headers' => self::JSON])->toArray();
        Assert::isMap($detail);

        return $detail;
    }

    /**
     * @return list<array{?int, int, ?int}> host, service and host group of each row, by kind, then host, then service
     */
    private function relationRows(int $id): array
    {
        /** @var list<array{host_host_id: int|string|null, service_service_id: int|string, hostgroup_hg_id: int|string|null}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT host_host_id, service_service_id, hostgroup_hg_id FROM servicegroup_relation WHERE servicegroup_sg_id = ?
                 ORDER BY hostgroup_hg_id IS NOT NULL, host_host_id, service_service_id',
            [$id],
        );

        return array_map(
            static fn (array $row): array => [
                $row['host_host_id'] === null ? null : (int) $row['host_host_id'],
                (int) $row['service_service_id'],
                $row['hostgroup_hg_id'] === null ? null : (int) $row['hostgroup_hg_id'],
            ],
            $rows,
        );
    }

    /**
     * @param list<int|string> $parameters
     */
    private function intValue(string $sql, array $parameters): int
    {
        $value = $this->connection->fetchOne($sql, $parameters);
        Assert::integerish($value);

        return (int) $value;
    }

    /**
     * @param list<int|string> $parameters
     *
     * @return list<int>
     */
    private function intColumn(string $sql, array $parameters): array
    {
        $values = $this->connection->fetchFirstColumn($sql, $parameters);
        Assert::allIntegerish($values);

        return array_map(static fn (mixed $value): int => (int) $value, $values);
    }

    /**
     * @param list<string> $actions the action types of the group's lines, in order
     * @param array<string, string> $someDetails details of the last line
     */
    private function assertLogged(int $id, array $actions, array $someDetails): void
    {
        self::assertSame(
            $actions,
            $this->realTimeConnection->fetchFirstColumn(
                "SELECT action_type FROM log_action WHERE object_type = 'servicegroup' AND object_id = ? ORDER BY action_log_id",
                [$id],
            ),
        );
        $details = $this->loggedDetails($id, $actions[count($actions) - 1]);
        foreach ($someDetails as $field => $value) {
            self::assertSame($value, $details[$field] ?? null, $field);
        }
    }

    /**
     * @return array<array-key, mixed> the details of the group's last line of this action
     */
    private function loggedDetails(int $id, string $action): array
    {
        $lineId = $this->realTimeConnection->fetchOne(
            "SELECT MAX(action_log_id) FROM log_action WHERE object_type = 'servicegroup' AND object_id = ? AND action_type = ?",
            [$id, $action],
        );

        return $this->realTimeConnection->fetchAllKeyValue(
            'SELECT field_name, field_value FROM log_action_modification WHERE action_log_id = ?',
            [$lineId],
        );
    }

    private function assertRefusedOn(string $field, ResponseInterface $response): void
    {
        $message = $response->toArray(false)['message'] ?? null;
        self::assertIsString($message);
        self::assertStringContainsString("[{$field}]", $message);
    }

    private function pollerUpdated(int $pollerId): string
    {
        $updated = $this->connection->fetchOne('SELECT updated FROM nagios_server WHERE id = ?', [$pollerId]);
        Assert::string($updated);

        return $updated;
    }

    private function insertAclResource(): int
    {
        $name = 'resource-' . Uuid::v4()->toRfc4122();

        return $this->insertRow('acl_resources', ['acl_res_name' => $name, 'acl_res_alias' => $name, 'acl_res_activate' => '1', 'changed' => 0]);
    }

    private function insertRule(string $name): int
    {
        return $this->insertRow('acl_groups', [
            'acl_group_name' => "{$name}-{$this->tag}",
            'acl_group_alias' => "{$name}-{$this->tag}",
            'acl_group_activate' => '1',
            'cloud_specific' => 1,
        ]);
    }

    private function insertDataset(int $ruleId, string $name, bool $allServiceGroups = false): int
    {
        $datasetId = $this->insertRow('acl_resources', [
            'acl_res_name' => $name,
            'acl_res_alias' => $name,
            'acl_res_activate' => '1',
            'all_servicegroups' => $allServiceGroups ? '1' : '0',
            'cloud_specific' => 1,
            'changed' => 0,
        ]);
        $this->connection->insert('acl_res_group_relations', ['acl_res_id' => $datasetId, 'acl_group_id' => $ruleId]);

        return $datasetId;
    }

    private function insertFilter(int $datasetId, int $ruleId, string $resourceIds): int
    {
        return $this->insertRow('dataset_filters', [
            'type' => 'servicegroup',
            'acl_resource_id' => $datasetId,
            'acl_group_id' => $ruleId,
            'resource_ids' => $resourceIds,
        ]);
    }

    /**
     * @return array{int, int} a rule whose service group filter holds the group, and its dataset, linked to the group
     */
    private function insertLinkedRule(string $name, int $serviceGroupId): array
    {
        $ruleId = $this->insertRule($name);
        $datasetId = $this->insertDataset($ruleId, "dataset_for_rule_{$name}_1");
        $this->insertFilter($datasetId, $ruleId, (string) $serviceGroupId);
        $this->connection->insert('acl_resources_sg_relations', ['acl_res_id' => $datasetId, 'sg_id' => $serviceGroupId]);

        return [$ruleId, $datasetId];
    }

    private function grantPair(int $accessGroupId, int $hostId, int $serviceId): void
    {
        $realTimeDatabaseName = $this->realTimeConnection->getDatabase();
        Assert::stringNotEmpty($realTimeDatabaseName);

        // Written through the configuration connection, so the row is rolled back with the test.
        $this->connection->executeStatement(
            sprintf(
                'INSERT INTO %s.centreon_acl (group_id, host_id, service_id) VALUES (:groupId, :hostId, :serviceId)',
                $this->connection->quoteSingleIdentifier($realTimeDatabaseName),
            ),
            ['groupId' => $accessGroupId, 'hostId' => $hostId, 'serviceId' => $serviceId],
        );
    }
}
