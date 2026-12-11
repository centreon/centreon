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

use App\MonitoringConfiguration\Domain\Repository\HostRepository;
use App\MonitoringConfiguration\Domain\Repository\HostTemplateRepository;
use App\MonitoringConfiguration\Domain\Repository\ServiceGroupRepository;
use App\MonitoringConfiguration\Domain\Repository\ServiceRepository;
use App\MonitoringConfiguration\Domain\Repository\ServiceTemplateRepository;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\ServiceGroup\GetServiceGroupProvider;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\ServiceGroup\ServiceGroupResourceBuilder;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\ServiceGroup\ServiceGroupResourceTransformer;
use App\Security\Domain\Repository\ResourceAccessRepository;
use App\Security\Domain\Service\AccessScopeResolver;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Uid\Uuid;
use Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\GrantsServiceGroupTopologyRole;
use Tests\App\Shared\ApiTestCase;
use Webmozart\Assert\Assert;

final class GetServiceGroupProviderTest extends ApiTestCase
{
    use GrantsServiceGroupTopologyRole;
    private const JSON = ['headers' => ['accept' => 'application/json']];

    private Connection $connection;

    private string $tag;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        $this->tag = Uuid::v4()->toRfc4122();
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('GET', $this->uri($this->insertServiceGroup('sg')));

        self::assertResponseStatusCodeSame(401);
    }

    public function testItIsForbiddenWithoutTheServiceGroupsPage(): void
    {
        $id = $this->insertServiceGroup('sg');
        $this->loginAsServiceGroupUser($this->connection, accessRight: null, tag: $this->tag);

        $response = $this->request('GET', $this->uri($id));

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to view service groups', $response->toArray(false)['message']);
    }

    public function testItReturnsTheGroupWithItsNamedRelations(): void
    {
        $id = $this->insertServiceGroup('web-sg', alias: 'Web services', comment: 'Front web', geoCoords: '48.85,2.35');
        $hostId = $this->insertHost('srv-web-01');
        $serviceId = $this->insertService('HTTP');
        $hostTemplateId = $this->insertHost('generic-host', register: '0');
        $serviceTemplateId = $this->insertService('generic-active-service', register: '0');
        $this->link($id, $hostId, $serviceId);
        $this->link($id, $hostTemplateId, $serviceTemplateId);
        $this->login();

        $body = $this->request('GET', $this->uri($id), self::JSON)->toArray();

        self::assertResponseStatusCodeSame(200);
        $this->assertSameKeysAndValues([
            'id' => $id,
            'name' => "web-sg-{$this->tag}",
            'alias' => 'Web services',
            'geo_coords' => '48.85,2.35',
            'comment' => 'Front web',
            'activated' => true,
            'services' => [
                ['id' => $serviceId, 'name' => "srv-web-01-{$this->tag} / HTTP", 'host' => ['id' => $hostId, 'name' => "srv-web-01-{$this->tag}"]],
            ],
            'service_templates' => [
                [
                    'host_template' => ['id' => $hostTemplateId, 'name' => "generic-host-{$this->tag}"],
                    'service_template' => ['id' => $serviceTemplateId, 'name' => 'generic-active-service'],
                ],
            ],
        ], $body);
    }

    public function testItReturnsTheHostAndServiceNamesAsStored(): void
    {
        $id = $this->insertServiceGroup('web-sg');
        $hostId = $this->insertHost('my host');
        $serviceId = $this->insertService('  HTTP ');
        $this->link($id, $hostId, $serviceId);
        $this->login();

        $body = $this->request('GET', $this->uri($id), self::JSON)->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame(
            [['id' => $serviceId, 'name' => "my host-{$this->tag} /   HTTP ", 'host' => ['id' => $hostId, 'name' => "my host-{$this->tag}"]]],
            $body['services'],
        );
    }

    public function testAPairOnANamelessHostTemplateIsLeftOut(): void
    {
        $id = $this->insertServiceGroup('web-sg');
        $hostTemplateId = $this->insertHost('generic-host', register: '0');
        $serviceTemplateId = $this->insertService('generic-active-service', register: '0');
        $this->connection->insert('host', ['host_name' => '', 'host_register' => '0', 'host_activate' => '1']);
        $namelessTemplateId = (int) $this->connection->lastInsertId();
        $this->link($id, $hostTemplateId, $serviceTemplateId);
        $this->link($id, $namelessTemplateId, $serviceTemplateId);
        $this->login();

        $body = $this->request('GET', $this->uri($id), self::JSON)->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame(
            [[
                'host_template' => ['id' => $hostTemplateId, 'name' => "generic-host-{$this->tag}"],
                'service_template' => ['id' => $serviceTemplateId, 'name' => 'generic-active-service'],
            ]],
            $body['service_templates'],
        );
    }

    public function testItLeavesOutTheUnsetFields(): void
    {
        $id = $this->insertServiceGroup('bare', activate: '0');
        $this->login();

        $body = $this->request('GET', $this->uri($id), self::JSON)->toArray();

        self::assertResponseStatusCodeSame(200);
        $this->assertSameKeysAndValues(['id' => $id, 'name' => "bare-{$this->tag}", 'activated' => false, 'services' => [], 'service_templates' => []], $body);
    }

    public function testAReadOnlyUserSeesOnlyTheServicesTheirAccessGroupsGrant(): void
    {
        $id = $this->insertServiceGroup('web-sg');
        $hostId = $this->insertHost('srv-web-01');
        $visibleServiceId = $this->insertService('HTTP');
        $hiddenServiceId = $this->insertService('Disk');
        $this->link($id, $hostId, $visibleServiceId);
        $this->link($id, $hostId, $hiddenServiceId);
        $user = $this->loginAsServiceGroupUser($this->connection, self::ACL_ACCESS_READ_ONLY, $this->tag);
        $this->grantServiceGroups($this->connection, $user['accessGroupId'], [$id], $this->tag);
        $this->grantPair($user['accessGroupId'], $hostId, $visibleServiceId);

        $body = $this->request('GET', $this->uri($id), self::JSON)->toArray();

        self::assertResponseStatusCodeSame(200);
        Assert::isList($body['services']);
        self::assertSame([$visibleServiceId], array_column($body['services'], 'id'));
    }

    public function testAGroupOutsideTheUsersScopeIsNotFound(): void
    {
        $grantedId = $this->insertServiceGroup('granted');
        $otherId = $this->insertServiceGroup('other');
        $user = $this->loginAsServiceGroupUser($this->connection, self::ACL_ACCESS_READ_WRITE, $this->tag);
        $this->grantServiceGroups($this->connection, $user['accessGroupId'], [$grantedId], $this->tag);

        $this->request('GET', $this->uri($otherId), self::JSON);

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideNotFoundIds(): iterable
    {
        yield 'unknown' => [(string) (\PHP_INT_MAX >> 33)];

        yield 'zero' => ['0'];

        yield 'not a number' => ['abc'];
    }

    #[DataProvider('provideNotFoundIds')]
    public function testAnUnknownOrInvalidIdIsNotFound(string $id): void
    {
        $this->login();

        $this->request('GET', '/api/configuration/service_groups/' . $id, self::JSON);

        self::assertResponseStatusCodeSame(404);
    }

    public function testOnCloudItListsTheResourceAccessRulesTheUserIsAMemberOf(): void
    {
        $id = $this->insertServiceGroup('web-sg');
        $memberRuleId = $this->insertRule('web-team');
        $otherRuleId = $this->insertRule('app-team');
        $this->linkRule($memberRuleId, $id);
        $this->linkRule($otherRuleId, $id);
        $user = $this->loginAsServiceGroupUser($this->connection, self::ACL_ACCESS_READ_ONLY, $this->tag);
        $this->grantServiceGroups($this->connection, $user['accessGroupId'], [$id], $this->tag);
        $this->connection->insert('acl_group_contacts_relations', ['acl_group_id' => $memberRuleId, 'contact_contact_id' => $user['contactId']]);
        $this->forceCloudPlatform();

        $body = $this->request('GET', $this->uri($id), self::JSON)->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame([['id' => $memberRuleId, 'name' => "web-team-{$this->tag}"]], $body['resource_access_rules']);
    }

    public function testOnCloudAUserAllowedToManageTheRulesSeesEveryRule(): void
    {
        $id = $this->insertServiceGroup('web-sg');
        $webRuleId = $this->insertRule('web-team');
        $appRuleId = $this->insertRule('app-team');
        $this->linkRule($webRuleId, $id);
        $this->linkRule($appRuleId, $id);
        // a member of no rule
        $user = $this->loginAsServiceGroupUser($this->connection, self::ACL_ACCESS_READ_ONLY, $this->tag);
        $this->grantServiceGroups($this->connection, $user['accessGroupId'], [$id], $this->tag);
        $this->grantResourceAccessManagementPage($this->connection, $user['accessGroupId'], $this->tag);
        $this->forceCloudPlatform();

        $body = $this->request('GET', $this->uri($id), self::JSON)->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame(
            [['id' => $appRuleId, 'name' => "app-team-{$this->tag}"], ['id' => $webRuleId, 'name' => "web-team-{$this->tag}"]],
            $body['resource_access_rules'],
        );
    }

    public function testOnPremiseTheResourceAccessRulesAreLeftOut(): void
    {
        $id = $this->insertServiceGroup('web-sg');
        $this->linkRule($this->insertRule('web-team'), $id);
        $this->login();

        $body = $this->request('GET', $this->uri($id), self::JSON)->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertArrayNotHasKey('resource_access_rules', $body);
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
     * The platform flag is bound from the environment, so the provider is rebuilt for the test.
     */
    private function forceCloudPlatform(): void
    {
        $container = self::getContainer();

        /** @var ServiceGroupResourceTransformer $transformer */
        $transformer = $container->get(ServiceGroupResourceTransformer::class);
        /** @var ServiceRepository $serviceRepository */
        $serviceRepository = $container->get(ServiceRepository::class);
        /** @var HostRepository $hostRepository */
        $hostRepository = $container->get(HostRepository::class);
        /** @var HostTemplateRepository $hostTemplateRepository */
        $hostTemplateRepository = $container->get(HostTemplateRepository::class);
        /** @var ServiceTemplateRepository $serviceTemplateRepository */
        $serviceTemplateRepository = $container->get(ServiceTemplateRepository::class);
        /** @var ResourceAccessRepository $resourceAccessRepository */
        $resourceAccessRepository = $container->get(ResourceAccessRepository::class);
        /** @var AccessScopeResolver $accessScopes */
        $accessScopes = $container->get(AccessScopeResolver::class);
        /** @var Security $security */
        $security = $container->get(Security::class);
        /** @var ServiceGroupRepository $serviceGroupRepository */
        $serviceGroupRepository = $container->get(ServiceGroupRepository::class);

        $builder = new ServiceGroupResourceBuilder(
            $transformer,
            $serviceRepository,
            $hostRepository,
            $hostTemplateRepository,
            $serviceTemplateRepository,
            $resourceAccessRepository,
            $accessScopes,
            $security,
            isCloudPlatform: true,
        );

        $container->set(GetServiceGroupProvider::class, new GetServiceGroupProvider($security, $serviceGroupRepository, $builder));
    }

    private function uri(int $id): string
    {
        return '/api/configuration/service_groups/' . $id;
    }

    private function insertServiceGroup(
        string $name,
        ?string $alias = null,
        ?string $comment = null,
        ?string $geoCoords = null,
        string $activate = '1',
    ): int {
        $this->connection->insert('servicegroup', [
            'sg_name' => "{$name}-{$this->tag}",
            'sg_alias' => $alias,
            'sg_comment' => $comment,
            'geo_coords' => $geoCoords,
            'sg_activate' => $activate,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function insertHost(string $name, string $register = '1'): int
    {
        $this->connection->insert('host', ['host_name' => "{$name}-{$this->tag}", 'host_register' => $register, 'host_activate' => '1']);

        return (int) $this->connection->lastInsertId();
    }

    private function insertService(string $description, string $register = '1'): int
    {
        $this->connection->insert('service', ['service_description' => $description, 'service_register' => $register]);

        return (int) $this->connection->lastInsertId();
    }

    private function link(int $serviceGroupId, int $hostId, int $serviceId): void
    {
        $this->connection->insert('servicegroup_relation', [
            'servicegroup_sg_id' => $serviceGroupId,
            'host_host_id' => $hostId,
            'service_service_id' => $serviceId,
        ]);
    }

    private function insertRule(string $name): int
    {
        $this->connection->insert('acl_groups', [
            'acl_group_name' => "{$name}-{$this->tag}",
            'acl_group_alias' => "{$name}-{$this->tag}",
            'acl_group_activate' => '1',
            'cloud_specific' => 1,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function linkRule(int $ruleId, int $serviceGroupId): void
    {
        $name = 'dataset-' . Uuid::v4()->toRfc4122();
        $this->connection->insert('acl_resources', ['acl_res_name' => $name, 'acl_res_alias' => $name, 'acl_res_activate' => '1', 'cloud_specific' => 1]);
        $datasetId = (int) $this->connection->lastInsertId();
        $this->connection->insert('acl_res_group_relations', ['acl_res_id' => $datasetId, 'acl_group_id' => $ruleId]);
        $this->connection->insert('acl_resources_sg_relations', ['acl_res_id' => $datasetId, 'sg_id' => $serviceGroupId]);
    }

    private function grantPair(int $accessGroupId, int $hostId, int $serviceId): void
    {
        /** @var Connection $realTimeConnection */
        $realTimeConnection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $realTimeDatabaseName = $realTimeConnection->getDatabase();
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
