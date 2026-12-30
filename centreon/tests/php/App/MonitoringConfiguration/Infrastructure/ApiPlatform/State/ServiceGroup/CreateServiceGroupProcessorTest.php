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

final class CreateServiceGroupProcessorTest extends ApiTestCase
{
    use GrantsServiceGroupTopologyRole;
    use ServiceGroupFixtures;
    private const URI = '/api/configuration/service_groups';
    private const JSON = ['accept' => 'application/json'];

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

    public function testItCreatesTheGroupAndAnswersItsDetailAsGetDoes(): void
    {
        $hostId = $this->insertHost('srv-web');
        $serviceId = $this->insertService('HTTP');
        $this->linkHostService($hostId, $serviceId);
        [$hostTemplateId, $serviceTemplateId] = $this->insertPair();
        $this->login();

        $body = $this->create([
            'name' => "  web front {$this->tag} ",
            'alias' => ' Web front ',
            'geo_coords' => '48.8566139,2.3522219',
            'comment' => 'Front servers',
            'activated' => false,
            'service_ids' => [$serviceId, $serviceId],
            'service_templates' => [
                ['host_template_id' => $hostTemplateId, 'service_template_id' => $serviceTemplateId],
                ['host_template_id' => $hostTemplateId, 'service_template_id' => $serviceTemplateId],
            ],
        ]);

        $id = $body['id'];
        Assert::integer($id);
        $expected = [
            'id' => $id,
            'name' => "web_front_{$this->tag}",
            'alias' => 'Web front',
            'geo_coords' => '48.856613,2.352221',
            'comment' => 'Front servers',
            'activated' => false,
            'services' => [['id' => $serviceId, 'name' => "srv-web-{$this->tag} / HTTP", 'host' => ['id' => $hostId, 'name' => "srv-web-{$this->tag}"]]],
            'service_templates' => [[
                'host_template' => ['id' => $hostTemplateId, 'name' => "generic-host-{$this->tag}"],
                'service_template' => ['id' => $serviceTemplateId, 'name' => 'generic-service'],
            ]],
        ];
        $this->assertSameKeysAndValues($expected, $body);
        $this->assertSameKeysAndValues($expected, $this->request('GET', self::URI . '/' . $id, ['headers' => self::JSON])->toArray());
        self::assertSame(2, $this->intValue('SELECT COUNT(*) FROM servicegroup_relation WHERE servicegroup_sg_id = ?', [$id]));
    }

    public function testTheUnsetValuesAreLeftOutAndStoredNull(): void
    {
        $this->login();

        $body = $this->create(['name' => "bare-{$this->tag}", 'alias' => 'Bare', 'geo_coords' => '', 'comment' => '']);

        $this->assertSameKeysAndValues(
            ['id' => $body['id'], 'name' => "bare-{$this->tag}", 'alias' => 'Bare', 'activated' => true, 'services' => [], 'service_templates' => []],
            $body,
        );
        self::assertSame(
            ['geo_coords' => null, 'sg_comment' => null, 'sg_activate' => '1'],
            $this->connection->fetchAssociative('SELECT geo_coords, sg_comment, sg_activate FROM servicegroup WHERE sg_id = ?', [$this->idOf($body)]),
        );
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "sg-{$this->tag}", 'alias' => 'sg']]);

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
        $this->loginAsServiceGroupUser($this->connection, $accessRight, $this->tag);

        $response = $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => ['name' => "sg-{$this->tag}", 'alias' => 'sg']]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to create service groups', $response->toArray(false)['message']);
        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM servicegroup WHERE sg_name = ?', ["sg-{$this->tag}"]));
    }

    public function testANameTakenOnceNormalizedWhateverItsCaseIsRefusedOnItsField(): void
    {
        $this->insertServiceGroupRow('Web_SG');
        $this->login();

        $response = $this->post(['name' => " web sg-{$this->tag}", 'alias' => 'Web']);

        self::assertResponseStatusCodeSame(422);
        $this->assertRefusedOn('name', $response);
    }

    public function testANameTakenByAGroupTheUserCannotSeeIsRefusedToo(): void
    {
        $hiddenId = $this->insertServiceGroupRow('hidden');
        $user = $this->loginAsServiceGroupUser($this->connection, self::ACL_ACCESS_READ_WRITE, $this->tag);
        $this->grantServiceGroups($this->connection, $user['accessGroupId'], [$this->insertServiceGroupRow('granted')], $this->tag);
        $this->request('GET', self::URI . '/' . $hiddenId, ['headers' => self::JSON]);
        self::assertResponseStatusCodeSame(404);

        $response = $this->post(['name' => "hidden-{$this->tag}", 'alias' => 'Hidden']);

        self::assertResponseStatusCodeSame(422);
        $this->assertRefusedOn('name', $response);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideInvalidValues(): iterable
    {
        yield 'no name' => [['alias' => 'a'], 'name'];

        yield 'a blank name' => [['name' => '   ', 'alias' => 'a'], 'name'];

        yield 'a name over 200 characters' => [['name' => str_repeat('n', 201), 'alias' => 'a'], 'name'];

        yield 'a name with a control character' => [['name' => "a\nb", 'alias' => 'a'], 'name'];

        yield 'no alias' => [['name' => 'n'], 'alias'];

        yield 'a blank alias' => [['name' => 'n', 'alias' => ' '], 'alias'];

        yield 'an alias over 200 characters' => [['name' => 'n', 'alias' => str_repeat('a', 201)], 'alias'];

        yield 'an alias with a control character' => [['name' => 'n', 'alias' => "a\tb"], 'alias'];

        yield 'coordinates out of range' => [['name' => 'n', 'alias' => 'a', 'geo_coords' => '91,0'], 'geo_coords'];

        yield 'blank coordinates' => [['name' => 'n', 'alias' => 'a', 'geo_coords' => '  '], 'geo_coords'];

        yield 'coordinates that are not a pair' => [['name' => 'n', 'alias' => 'a', 'geo_coords' => '48.85'], 'geo_coords'];

        yield 'a comment over 65535 bytes' => [['name' => 'n', 'alias' => 'a', 'comment' => str_repeat('é', 32768)], 'comment'];

        yield 'a service id that is not positive' => [['name' => 'n', 'alias' => 'a', 'service_ids' => [0]], 'service_ids[0]'];

        yield 'an incomplete service template pair' => [['name' => 'n', 'alias' => 'a', 'service_templates' => [['host_template_id' => 1]]], 'service_templates[0].service_template_id'];
    }

    /**
     * @param array<string, mixed> $body
     */
    #[DataProvider('provideInvalidValues')]
    public function testAnInvalidValueIsRefusedOnItsField(array $body, string $field): void
    {
        $this->login();
        if (isset($body['name']) && $body['name'] === 'n') {
            $body['name'] = "n-{$this->tag}";
        }

        $response = $this->post($body);

        self::assertResponseStatusCodeSame(422);
        $this->assertRefusedOn($field, $response);
    }

    public function testTheBoundsAreAccepted(): void
    {
        $this->login();
        $name = mb_substr(str_repeat("b-{$this->tag}", 6), 0, 200);

        $body = $this->create(['name' => $name, 'alias' => str_repeat('a', 200), 'comment' => str_repeat('é', 32767) . 'e']);

        self::assertSame($name, $body['name']);
    }

    /**
     * @return iterable<string, array{'unknown'|'host group only'|'meta'|'anomaly'|'template'}>
     */
    public static function provideServicesNotOffered(): iterable
    {
        yield 'unknown' => ['unknown'];

        yield 'linked to a host group only' => ['host group only'];

        yield 'a meta service' => ['meta'];

        yield 'an anomaly detection service' => ['anomaly'];

        yield 'a service template' => ['template'];
    }

    /**
     * @param 'unknown'|'host group only'|'meta'|'anomaly'|'template' $kind
     */
    #[DataProvider('provideServicesNotOffered')]
    public function testAServiceTheSelectorDoesNotOfferIsRefused(string $kind): void
    {
        $hostId = $this->insertHost('srv');
        $serviceId = match ($kind) {
            'unknown' => $this->insertService('HTTP') + 1000000,
            'host group only' => $this->insertService('HTTP'),
            'meta' => $this->insertService('meta', register: '2'),
            'anomaly' => $this->insertService('anomaly', register: '3'),
            'template' => $this->insertService('tpl', register: '0'),
        };
        if ($kind === 'host group only') {
            $this->linkHostService(null, $serviceId, $this->insertHostGroup('hg'));
        } elseif ($kind !== 'unknown') {
            $this->linkHostService($hostId, $serviceId);
        }
        $this->login();

        $response = $this->post(['name' => "sg-{$this->tag}", 'alias' => 'sg', 'service_ids' => [$serviceId]]);

        self::assertResponseStatusCodeSame(422);
        $this->assertRefusedOn('service_ids', $response);
    }

    public function testAServiceTheUserCannotSeeIsRefused(): void
    {
        $hostId = $this->insertHost('srv');
        $visibleId = $this->insertService('HTTP');
        $hiddenId = $this->insertService('Disk');
        $this->linkHostService($hostId, $visibleId);
        $this->linkHostService($hostId, $hiddenId);
        $user = $this->loginAsServiceGroupUser($this->connection, self::ACL_ACCESS_READ_WRITE, $this->tag);
        $this->grantPair($user['accessGroupId'], $hostId, $visibleId);

        $response = $this->post(['name' => "sg-{$this->tag}", 'alias' => 'sg', 'service_ids' => [$visibleId, $hiddenId]]);

        self::assertResponseStatusCodeSame(422);
        $this->assertRefusedOn('service_ids', $response);
    }

    public function testAServiceAlsoLinkedToAHostGroupIsStoredOnItsLowestDirectHost(): void
    {
        $lowHostId = $this->insertHost('low');
        $highHostId = $this->insertHost('high');
        $serviceId = $this->insertService('HTTP');
        $this->linkHostService($highHostId, $serviceId);
        $this->linkHostService($lowHostId, $serviceId);
        $hostGroupId = $this->insertHostGroup('hg');
        $this->linkHostService(null, $serviceId, $hostGroupId);
        $this->login();

        $body = $this->create(['name' => "sg-{$this->tag}", 'alias' => 'sg', 'service_ids' => [$serviceId]]);

        $id = $this->idOf($body);
        self::assertSame(
            [$lowHostId],
            $this->intColumn('SELECT host_host_id FROM servicegroup_relation WHERE servicegroup_sg_id = ? AND service_service_id = ?', [$id, $serviceId]),
        );
        self::assertSame(1, $this->intValue('SELECT COUNT(*) FROM servicegroup_relation WHERE servicegroup_sg_id = ?', [$id]));
        self::assertSame(0, $this->intValue('SELECT COUNT(*) FROM servicegroup_relation WHERE servicegroup_sg_id = ? AND hostgroup_hg_id IS NOT NULL', [$id]));
    }

    public function testAPairTheSelectorDoesNotOfferIsRefused(): void
    {
        [$hostTemplateId, $serviceTemplateId] = $this->insertPair();
        $this->login();

        $response = $this->post(['name' => "sg-{$this->tag}", 'alias' => 'sg', 'service_templates' => [
            ['host_template_id' => $hostTemplateId, 'service_template_id' => $serviceTemplateId],
            ['host_template_id' => $hostTemplateId, 'service_template_id' => $this->insertService('unlinked', register: '0')],
        ]]);

        self::assertResponseStatusCodeSame(422);
        $this->assertRefusedOn('service_templates', $response);
    }

    public function testOnPremiseTheRulesAreIgnoredAndLeftOut(): void
    {
        $this->login();

        $body = $this->create(['name' => "sg-{$this->tag}", 'alias' => 'sg', 'resource_access_rule_ids' => [999999999]]);

        self::assertArrayNotHasKey('resource_access_rules', $body);
        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM acl_resources_sg_relations WHERE sg_id = ?', [$this->idOf($body)]));
    }

    /**
     * @return iterable<string, array{list<mixed>}>
     */
    public static function provideMalformedRuleIds(): iterable
    {
        yield 'not an integer' => [['x']];

        yield 'not positive' => [[0]];
    }

    /**
     * @param list<mixed> $ruleIds
     */
    #[DataProvider('provideMalformedRuleIds')]
    public function testOnPremiseMalformedRuleIdsAreIgnored(array $ruleIds): void
    {
        $this->login();

        $body = $this->create(['name' => "sg-{$this->tag}", 'alias' => 'sg', 'resource_access_rule_ids' => $ruleIds]);

        self::assertArrayNotHasKey('resource_access_rules', $body);
        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM acl_resources_sg_relations WHERE sg_id = ?', [$this->idOf($body)]));
    }

    public function testOnPremiseAnAdminCreationFlagsThePollersEveryAclResourceAndIsLogged(): void
    {
        $pollerId = $this->insertPoller();
        $otherPollerId = $this->insertPoller();
        $hostId = $this->insertHost('srv', pollerId: $pollerId);
        $serviceId = $this->insertService('HTTP');
        $this->linkHostService($hostId, $serviceId);
        $this->insertHost('other', pollerId: $otherPollerId);
        $resourceId = $this->insertAclResource();
        $this->login();

        $body = $this->create(['name' => "sg-{$this->tag}", 'alias' => 'sg', 'service_ids' => [$serviceId]]);

        self::assertSame(['1', '0'], [$this->pollerUpdated($pollerId), $this->pollerUpdated($otherPollerId)]);
        self::assertSame(1, $this->intValue('SELECT changed FROM acl_resources WHERE acl_res_id = ?', [$resourceId]));
        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM acl_resources_sg_relations WHERE sg_id = ?', [$this->idOf($body)]));
        $this->assertLoggedCreation($this->idOf($body), "sg-{$this->tag}", ['sg_hServices' => "{$hostId}-{$serviceId}"]);
    }

    public function testADisabledGroupFlagsNoPoller(): void
    {
        $pollerId = $this->insertPoller();
        $serviceId = $this->insertService('HTTP');
        $this->linkHostService($this->insertHost('srv', pollerId: $pollerId), $serviceId);
        $this->login();

        $this->create(['name' => "sg-{$this->tag}", 'alias' => 'sg', 'activated' => false, 'service_ids' => [$serviceId]]);

        self::assertSame('0', $this->pollerUpdated($pollerId));
    }

    public function testOnPremiseANonAdminCreatorKeepsAccessThroughTheResourcesOfTheirGroups(): void
    {
        $pollerId = $this->insertPoller();
        $hostId = $this->insertHost('srv', pollerId: $pollerId);
        $serviceId = $this->insertService('HTTP');
        $this->linkHostService($hostId, $serviceId);
        $user = $this->loginAsServiceGroupUser($this->connection, self::ACL_ACCESS_READ_WRITE, $this->tag);
        $this->grantPair($user['accessGroupId'], $hostId, $serviceId);
        $this->grantServiceGroups($this->connection, $user['accessGroupId'], [], $this->tag);
        $resourceId = $this->intValue('SELECT acl_res_id FROM acl_res_group_relations WHERE acl_group_id = ?', [$user['accessGroupId']]);
        $otherResourceId = $this->insertAclResource();
        $this->connection->update('acl_groups', ['acl_group_changed' => 0], ['acl_group_id' => $user['accessGroupId']]);

        $body = $this->create(['name' => "sg-{$this->tag}", 'alias' => 'sg', 'service_ids' => [$serviceId]]);

        self::assertSame([$resourceId], $this->intColumn('SELECT acl_res_id FROM acl_resources_sg_relations WHERE sg_id = ?', [$this->idOf($body)]));
        self::assertSame(1, $this->intValue('SELECT acl_group_changed FROM acl_groups WHERE acl_group_id = ?', [$user['accessGroupId']]));
        self::assertSame(0, $this->intValue('SELECT changed FROM acl_resources WHERE acl_res_id = ?', [$otherResourceId]));
        self::assertSame('1', $this->pollerUpdated($pollerId));
        $this->assertLoggedCreation($this->idOf($body), "sg-{$this->tag}", ['sg_hServices' => "{$hostId}-{$serviceId}"]);
        $this->request('GET', self::URI . '/' . $this->idOf($body), ['headers' => self::JSON]);
        self::assertResponseStatusCodeSame(200);
    }

    public function testOnCloudARuleIsMandatory(): void
    {
        $this->forceCloudPlatform();
        $this->login();

        $response = $this->post(['name' => "sg-{$this->tag}", 'alias' => 'sg']);

        self::assertResponseStatusCodeSame(422);
        $this->assertRefusedOn('resource_access_rule_ids', $response);
    }

    public function testOnCloudAnUnknownRuleIsRefusedBeforeAnythingIsWritten(): void
    {
        $this->forceCloudPlatform();
        $ruleId = $this->insertRule('web-team');
        $this->login();

        $response = $this->post(['name' => "sg-{$this->tag}", 'alias' => 'sg', 'resource_access_rule_ids' => [$ruleId, $ruleId + 1000000]]);

        self::assertResponseStatusCodeSame(422);
        $this->assertRefusedOn('resource_access_rule_ids', $response);
        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM servicegroup WHERE sg_name = ?', ["sg-{$this->tag}"]));
        self::assertSame(0, $this->intValue('SELECT COUNT(*) FROM acl_res_group_relations WHERE acl_group_id = ?', [$ruleId]));
    }

    public function testOnCloudARuleTheUserIsNotAMemberOfIsRefused(): void
    {
        $this->forceCloudPlatform();
        $memberRuleId = $this->insertRule('member');
        $otherRuleId = $this->insertRule('other');
        $user = $this->loginAsServiceGroupUser($this->connection, self::ACL_ACCESS_READ_WRITE, $this->tag);
        $this->connection->insert('acl_group_contacts_relations', ['acl_group_id' => $memberRuleId, 'contact_contact_id' => $user['contactId']]);

        $response = $this->post(['name' => "sg-{$this->tag}", 'alias' => 'sg', 'resource_access_rule_ids' => [$memberRuleId, $otherRuleId]]);

        self::assertResponseStatusCodeSame(422);
        $this->assertRefusedOn('resource_access_rule_ids', $response);
    }

    public function testOnCloudAUserAllowedToManageTheRulesGivesARuleTheyAreNotAMemberOf(): void
    {
        $this->forceCloudPlatform();
        $ruleId = $this->insertRule('other-team');
        $user = $this->loginAsServiceGroupUser($this->connection, self::ACL_ACCESS_READ_WRITE, $this->tag);
        $this->grantResourceAccessManagementPage($this->connection, $user['accessGroupId'], $this->tag);

        $body = $this->create(['name' => "sg-{$this->tag}", 'alias' => 'sg', 'resource_access_rule_ids' => [$ruleId]]);

        self::assertSame([['id' => $ruleId, 'name' => "other-team-{$this->tag}"]], $body['resource_access_rules']);
        self::assertSame(1, $this->intValue(
            'SELECT COUNT(*) FROM acl_resources_sg_relations arsr
             INNER JOIN acl_res_group_relations argr ON argr.acl_res_id = arsr.acl_res_id
             WHERE arsr.sg_id = ? AND argr.acl_group_id = ?',
            [$this->idOf($body), $ruleId],
        ));
    }

    public function testOnCloudAnAdminGivesTheGroupToItsRulesThroughTheirDatasetsAndTheSideEffectsFollow(): void
    {
        $this->forceCloudPlatform();
        $pollerId = $this->insertPoller();
        $hostId = $this->insertHost('srv', pollerId: $pollerId);
        $serviceId = $this->insertService('HTTP');
        $this->linkHostService($hostId, $serviceId);
        $listingRuleId = $this->insertRule('listing');
        $listingDatasetId = $this->insertDataset($listingRuleId, 'dataset_for_rule_x_4');
        $listingFilterId = $this->insertFilter($listingDatasetId, $listingRuleId, '7');
        $allRuleId = $this->insertRule('all');
        $allDatasetId = $this->insertDataset($allRuleId, 'dataset_for_rule_y_1');
        $allFilterId = $this->insertFilter($allDatasetId, $allRuleId, '');
        $newRuleId = $this->insertRule('new');
        $this->login();

        $body = $this->create([
            'name' => "sg-{$this->tag}",
            'alias' => 'sg',
            'service_ids' => [$serviceId],
            'resource_access_rule_ids' => [$listingRuleId, $allRuleId, $newRuleId],
        ]);

        $id = $body['id'];
        Assert::integer($id);
        $newDatasetId = $this->intValue('SELECT acl_res_id FROM acl_res_group_relations WHERE acl_group_id = ?', [$newRuleId]);
        self::assertSame(
            [$listingDatasetId, $allDatasetId, $newDatasetId],
            $this->intColumn('SELECT acl_res_id FROM acl_resources_sg_relations WHERE sg_id = ? ORDER BY acl_res_id', [$id]),
        );
        self::assertSame("7,{$id}", $this->filterResourceIds($listingFilterId));
        self::assertSame('', $this->filterResourceIds($allFilterId));
        self::assertSame(
            ['acl_res_name' => "dataset_for_rule_{$newRuleId}_1", 'cloud_specific' => 1, 'all_image_folders' => 0, 'type' => 'servicegroup', 'resource_ids' => (string) $id],
            $this->connection->fetchAssociative(
                'SELECT ar.acl_res_name, ar.cloud_specific, CAST(ar.all_image_folders AS SIGNED) AS all_image_folders, df.type, df.resource_ids
                 FROM acl_resources ar INNER JOIN dataset_filters df ON df.acl_resource_id = ar.acl_res_id
                 WHERE ar.acl_res_id = ?',
                [$newDatasetId],
            ),
        );
        self::assertSame(['all', 'listing', 'new'], $this->ruleNames($body));
        $this->assertSameKeysAndValues($body, $this->request('GET', self::URI . '/' . $id, ['headers' => self::JSON])->toArray());
        self::assertSame('1', $this->pollerUpdated($pollerId));
        self::assertSame(1, $this->intValue('SELECT changed FROM acl_resources WHERE acl_res_id = ?', [$listingDatasetId]));
        $this->assertLoggedCreation($id, "sg-{$this->tag}", ['resource_access_rules' => "{$listingRuleId},{$allRuleId},{$newRuleId}"]);
    }

    public function testOnCloudANonAdminCreatorGetsTheGroupThroughItsRulesOnly(): void
    {
        $this->forceCloudPlatform();
        $pollerId = $this->insertPoller();
        $hostId = $this->insertHost('srv', pollerId: $pollerId);
        $serviceId = $this->insertService('HTTP');
        $this->linkHostService($hostId, $serviceId);
        $ruleId = $this->insertRule('team');
        $user = $this->loginAsServiceGroupUser($this->connection, self::ACL_ACCESS_READ_WRITE, $this->tag);
        $this->connection->insert('acl_group_contacts_relations', ['acl_group_id' => $ruleId, 'contact_contact_id' => $user['contactId']]);
        $this->grantPair($user['accessGroupId'], $hostId, $serviceId);
        $this->grantServiceGroups($this->connection, $user['accessGroupId'], [], $this->tag);
        $this->connection->update('acl_groups', ['acl_group_changed' => 0], ['acl_group_id' => $user['accessGroupId']]);

        $body = $this->create(['name' => "sg-{$this->tag}", 'alias' => 'sg', 'service_ids' => [$serviceId], 'resource_access_rule_ids' => [$ruleId]]);

        $ruleDatasetId = $this->intValue('SELECT acl_res_id FROM acl_res_group_relations WHERE acl_group_id = ?', [$ruleId]);
        self::assertSame(
            [$ruleDatasetId],
            $this->intColumn('SELECT acl_res_id FROM acl_resources_sg_relations WHERE sg_id = ?', [$this->idOf($body)]),
        );
        self::assertSame([['id' => $ruleId, 'name' => "team-{$this->tag}"]], $body['resource_access_rules']);
        $this->assertSameKeysAndValues($body, $this->request('GET', self::URI . '/' . $this->idOf($body), ['headers' => self::JSON])->toArray());
        self::assertSame(1, $this->intValue('SELECT acl_group_changed FROM acl_groups WHERE acl_group_id = ?', [$user['accessGroupId']]));
        self::assertSame('1', $this->pollerUpdated($pollerId));
        $this->assertLoggedCreation($this->idOf($body), "sg-{$this->tag}", ['resource_access_rules' => (string) $ruleId]);
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return list<string>
     */
    private function ruleNames(array $body): array
    {
        $rules = $body['resource_access_rules'] ?? null;
        Assert::isList($rules);

        $names = [];
        foreach ($rules as $rule) {
            Assert::isArray($rule);
            Assert::string($rule['name']);
            $names[] = explode('-', $rule['name'])[0];
        }
        sort($names);

        return $names;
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
    private function post(array $body): ResponseInterface
    {
        return $this->request('POST', self::URI, ['headers' => self::JSON, 'json' => $body]);
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private function create(array $body): array
    {
        $response = $this->post($body);
        self::assertResponseStatusCodeSame(201, $response->getContent(false));
        $created = $response->toArray();
        Assert::isMap($created);

        return $created;
    }

    /**
     * @param array<string, mixed> $body
     */
    private function idOf(array $body): int
    {
        Assert::integer($body['id'] ?? null);

        return $body['id'];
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
     * @param array<string, string> $someDetails
     */
    private function assertLoggedCreation(int $id, string $name, array $someDetails): void
    {
        self::assertSame(
            [['action_type' => 'a', 'object_name' => $name]],
            $this->realTimeConnection->fetchAllAssociative(
                "SELECT action_type, object_name FROM log_action WHERE object_type = 'servicegroup' AND object_id = ?",
                [$id],
            ),
        );
        $details = $this->realTimeConnection->fetchAllKeyValue(
            "SELECT lam.field_name, lam.field_value
             FROM log_action_modification lam
             INNER JOIN log_action la ON la.action_log_id = lam.action_log_id
             WHERE la.object_type = 'servicegroup' AND la.object_id = ?",
            [$id],
        );
        self::assertSame($name, $details['sg_name'] ?? null);
        foreach ($someDetails as $field => $value) {
            self::assertSame($value, $details[$field] ?? null, $field);
        }
    }

    private function assertRefusedOn(string $field, ResponseInterface $response): void
    {
        $message = $response->toArray(false)['message'] ?? null;
        self::assertIsString($message);
        self::assertStringContainsString("[{$field}]", $message);
    }

    /**
     * The order of the keys is not part of the contract.
     *
     * @param array<string, mixed> $expected
     * @param array<array-key, mixed> $actual
     */
    private function assertSameKeysAndValues(array $expected, array $actual): void
    {
        ksort($expected);
        ksort($actual);

        self::assertSame($expected, $actual);
    }

    /**
     * @return array{int, int} a service template linked to a host template
     */
    private function insertPair(): array
    {
        $hostTemplateId = $this->insertHost('generic-host', register: '0');
        $serviceTemplateId = $this->insertService('generic-service', register: '0');
        $this->linkHostService($hostTemplateId, $serviceTemplateId);

        return [$hostTemplateId, $serviceTemplateId];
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

    private function insertDataset(int $ruleId, string $name): int
    {
        $datasetId = $this->insertRow('acl_resources', [
            'acl_res_name' => $name,
            'acl_res_alias' => $name,
            'acl_res_activate' => '1',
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

    private function filterResourceIds(int $filterId): mixed
    {
        return $this->connection->fetchOne('SELECT resource_ids FROM dataset_filters WHERE id = ?', [$filterId]);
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
