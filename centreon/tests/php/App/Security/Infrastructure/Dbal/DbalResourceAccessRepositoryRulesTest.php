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

namespace Tests\App\Security\Infrastructure\Dbal;

use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\ResourceAccessRule;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Infrastructure\Dbal\DbalAccessGroupRepository;
use App\Security\Infrastructure\Dbal\DbalResourceAccessRepository;
use App\Shared\Domain\Collection;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * The Cloud resource access rules: Access Groups flagged `cloud_specific`, giving access through their ACL resources.
 */
final class DbalResourceAccessRepositoryRulesTest extends KernelTestCase
{
    private Connection $connection;

    private DbalResourceAccessRepository $repository;

    private string $tag;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        /** @var Connection $realTimeConnection */
        $realTimeConnection = self::getContainer()->get('doctrine.dbal.realtime_connection');

        $this->repository = new DbalResourceAccessRepository($this->connection, $realTimeConnection, new DbalAccessGroupRepository($this->connection));
        $this->tag = Uuid::v4()->toRfc4122();
    }

    public function testItListsTheCloudRulesOfAServiceGroupByName(): void
    {
        $serviceGroupId = $this->insertServiceGroup();
        $otherGroupId = $this->insertServiceGroup();
        $webRuleId = $this->insertRule("web-{$this->tag}");
        $appRuleId = $this->insertRule("app-{$this->tag}", activated: false);
        $onPremiseGroupId = $this->insertRule("on-premise-{$this->tag}", cloudSpecific: false);
        $otherRuleId = $this->insertRule("other-{$this->tag}");
        $namelessRuleId = $this->insertRule('');

        // two datasets of the web rule hold the group: the rule is listed once
        $this->linkToServiceGroup($this->insertDataset($webRuleId), $serviceGroupId);
        $this->linkToServiceGroup($this->insertDataset($webRuleId), $serviceGroupId);
        $this->linkToServiceGroup($this->insertDataset($appRuleId), $serviceGroupId);
        $this->linkToServiceGroup($this->insertDataset($onPremiseGroupId), $serviceGroupId);
        $this->linkToServiceGroup($this->insertDataset($namelessRuleId), $serviceGroupId);
        $this->linkToServiceGroup($this->insertDataset($otherRuleId), $otherGroupId);

        $rules = $this->repository->findRulesByServiceGroup(new ServiceGroupId($serviceGroupId));

        self::assertSame(
            [[$appRuleId, "app-{$this->tag}"], [$webRuleId, "web-{$this->tag}"]],
            array_map(static fn (ResourceAccessRule $rule): array => [$rule->id->value, $rule->name], $rules->toArray()),
        );
    }

    public function testARuleGrantingAllServiceGroupsHoldsEveryGroup(): void
    {
        $serviceGroupId = $this->insertServiceGroup();
        $allGroupsRuleId = $this->insertRule("all-groups-{$this->tag}");
        $otherRuleId = $this->insertRule("other-{$this->tag}");
        $onPremiseGroupId = $this->insertRule("on-premise-{$this->tag}", cloudSpecific: false);

        // a dataset granting all service groups has no relation row, only the flag
        $this->insertDataset($allGroupsRuleId, allServiceGroups: true);
        $this->insertDataset($onPremiseGroupId, allServiceGroups: true);
        $this->linkToServiceGroup($this->insertDataset($otherRuleId), $this->insertServiceGroup());

        $rules = $this->repository->findRulesByServiceGroup(new ServiceGroupId($serviceGroupId));

        self::assertSame(
            [[$allGroupsRuleId, "all-groups-{$this->tag}"]],
            array_map(static fn (ResourceAccessRule $rule): array => [$rule->id->value, $rule->name], $rules->toArray()),
        );
    }

    public function testAServiceGroupWithoutRuleHasNone(): void
    {
        self::assertCount(0, $this->repository->findRulesByServiceGroup(new ServiceGroupId($this->insertServiceGroup())));
    }

    public function testTheRuleIdsOfAServiceGroupIncludeARuleWithoutName(): void
    {
        $serviceGroupId = $this->insertServiceGroup();
        $webRuleId = $this->insertRule("web-{$this->tag}");
        $namelessRuleId = $this->insertRule('');
        $onPremiseGroupId = $this->insertRule("on-premise-{$this->tag}", cloudSpecific: false);
        $this->linkToServiceGroup($this->insertDataset($namelessRuleId), $serviceGroupId);
        $this->linkToServiceGroup($this->insertDataset($webRuleId), $serviceGroupId);
        $this->linkToServiceGroup($this->insertDataset($webRuleId), $serviceGroupId);
        $this->linkToServiceGroup($this->insertDataset($onPremiseGroupId), $serviceGroupId);
        $this->linkToServiceGroup($this->insertDataset($this->insertRule("other-{$this->tag}")), $this->insertServiceGroup());

        $ids = $this->repository->findRuleIdsByServiceGroup(new ServiceGroupId($serviceGroupId));

        self::assertSame(
            [min($webRuleId, $namelessRuleId), max($webRuleId, $namelessRuleId)],
            array_map(static fn (AccessGroupId $id): int => $id->value, $ids->toArray()),
        );
    }

    public function testTheRuleIdsOfAServiceGroupIncludeARuleGrantingAllServiceGroupsBeforeItsRelationRow(): void
    {
        $serviceGroupId = $this->insertServiceGroup();
        $allGroupsRuleId = $this->insertRule("all-groups-{$this->tag}");
        $onPremiseGroupId = $this->insertRule("on-premise-{$this->tag}", cloudSpecific: false);

        // a dataset granting all service groups has no relation row, only the flag
        $this->insertDataset($allGroupsRuleId, allServiceGroups: true);
        $this->insertDataset($onPremiseGroupId, allServiceGroups: true);
        $this->linkToServiceGroup($this->insertDataset($this->insertRule("other-{$this->tag}")), $this->insertServiceGroup());

        $ids = $this->repository->findRuleIdsByServiceGroup(new ServiceGroupId($serviceGroupId));

        self::assertSame([$allGroupsRuleId], array_map(static fn (AccessGroupId $id): int => $id->value, $ids->toArray()));
    }

    public function testTheRulesGrantingAllServiceGroupsAreTheCloudRulesOfADatasetCarryingTheFlagActiveOrNot(): void
    {
        $allGroupsRuleId = $this->insertRule("all-groups-{$this->tag}");
        $inactiveRuleId = $this->insertRule("inactive-{$this->tag}", activated: false);
        $inactiveDatasetRuleId = $this->insertRule("inactive-dataset-{$this->tag}");
        $onPremiseGroupId = $this->insertRule("on-premise-{$this->tag}", cloudSpecific: false);
        $listingRuleId = $this->insertRule("listing-{$this->tag}");
        $this->insertDataset($allGroupsRuleId, allServiceGroups: true);
        $this->insertDataset($inactiveRuleId, allServiceGroups: true);
        $this->insertDataset($inactiveDatasetRuleId, allServiceGroups: true, activated: false);
        $this->insertDataset($onPremiseGroupId, allServiceGroups: true);
        $this->linkToServiceGroup($this->insertDataset($listingRuleId), $this->insertServiceGroup());

        $ids = array_map(static fn (AccessGroupId $id): int => $id->value, $this->repository->findRuleIdsGrantingAllServiceGroups()->toArray());

        foreach ([$allGroupsRuleId, $inactiveRuleId, $inactiveDatasetRuleId] as $id) {
            self::assertContains($id, $ids);
        }
        self::assertNotContains($onPremiseGroupId, $ids);
        self::assertNotContains($listingRuleId, $ids);
    }

    public function testTheUserIsAMemberOfTheRulesListingThemOrOneOfTheirContactGroups(): void
    {
        $userId = $this->insertContact();
        $contactGroupId = $this->insertContactGroup($userId);
        $directRuleId = $this->insertRule("direct-{$this->tag}", activated: false);
        $viaGroupRuleId = $this->insertRule("via-group-{$this->tag}");
        $otherRuleId = $this->insertRule("other-{$this->tag}");
        $onPremiseGroupId = $this->insertRule("on-premise-{$this->tag}", cloudSpecific: false);
        $this->connection->insert('acl_group_contacts_relations', ['acl_group_id' => $directRuleId, 'contact_contact_id' => $userId]);
        $this->connection->insert('acl_group_contacts_relations', ['acl_group_id' => $onPremiseGroupId, 'contact_contact_id' => $userId]);
        $this->connection->insert('acl_group_contactgroups_relations', ['acl_group_id' => $viaGroupRuleId, 'cg_cg_id' => $contactGroupId]);
        $this->connection->insert('acl_group_contacts_relations', ['acl_group_id' => $otherRuleId, 'contact_contact_id' => $this->insertContact()]);

        $scope = $this->repository->findResourceAccessRuleScope(new UserId($userId));

        self::assertFalse($scope->isUnrestricted());
        $this->assertScopeAmong([$directRuleId, $viaGroupRuleId], [$directRuleId, $viaGroupRuleId, $otherRuleId, $onPremiseGroupId], $scope->allowedIdValues());
    }

    public function testTheRulesForAllContactsIncludeEveryUser(): void
    {
        $userId = $this->insertContact();
        $allContactsRuleId = $this->insertRule("all-contacts-{$this->tag}", allContacts: true);
        $allContactGroupsRuleId = $this->insertRule("all-groups-{$this->tag}", allContactGroups: true);

        $this->assertScopeAmong(
            [$allContactsRuleId],
            [$allContactsRuleId, $allContactGroupsRuleId],
            $this->repository->findResourceAccessRuleScope(new UserId($userId))->allowedIdValues(),
        );
    }

    public function testTheRulesForAllContactGroupsIncludeAUserInAnyContactGroup(): void
    {
        $userId = $this->insertContact();
        // two contact groups: the membership check reads several rows
        $this->insertContactGroup($userId);
        $this->insertContactGroup($userId);
        $allContactGroupsRuleId = $this->insertRule("all-groups-{$this->tag}", allContactGroups: true);

        $this->assertScopeAmong(
            [$allContactGroupsRuleId],
            [$allContactGroupsRuleId],
            $this->repository->findResourceAccessRuleScope(new UserId($userId))->allowedIdValues(),
        );
    }

    public function testTheExistingRuleIdsAreTheCloudAccessGroupsAmongThemActiveOrNot(): void
    {
        $activeRuleId = $this->insertRule("active-{$this->tag}");
        $inactiveRuleId = $this->insertRule("inactive-{$this->tag}", activated: false);
        $onPremiseGroupId = $this->insertRule("on-premise-{$this->tag}", cloudSpecific: false);
        $unknownId = $activeRuleId + $inactiveRuleId + $onPremiseGroupId;

        $ids = $this->repository->findExistingRuleIds(new Collection(
            array_map(static fn (int $id): AccessGroupId => new AccessGroupId($id), [$inactiveRuleId, $onPremiseGroupId, $unknownId, $activeRuleId]),
            AccessGroupId::class,
        ));

        self::assertSame([$activeRuleId, $inactiveRuleId], array_map(static fn (AccessGroupId $id): int => $id->value, $ids->toArray()));
    }

    public function testNoIdHasNoExistingRule(): void
    {
        self::assertCount(0, $this->repository->findExistingRuleIds(new Collection([], AccessGroupId::class)));
    }

    /**
     * Other tests may leave rules applying to every user: only the rules of this test are compared.
     *
     * @param list<int> $expected
     * @param list<int> $ofThisTest
     * @param list<int> $allowed
     */
    private function assertScopeAmong(array $expected, array $ofThisTest, array $allowed): void
    {
        $actual = array_values(array_intersect($ofThisTest, $allowed));
        sort($actual);
        sort($expected);

        self::assertSame($expected, $actual);
    }

    private function insertServiceGroup(): int
    {
        $this->connection->insert('servicegroup', ['sg_name' => 'sg-' . Uuid::v4()->toRfc4122()]);

        return (int) $this->connection->lastInsertId();
    }

    private function insertRule(
        string $name,
        bool $cloudSpecific = true,
        bool $activated = true,
        bool $allContacts = false,
        bool $allContactGroups = false,
    ): int {
        $this->connection->insert('acl_groups', [
            'acl_group_name' => $name,
            'acl_group_alias' => $name,
            'acl_group_activate' => $activated ? '1' : '0',
            'cloud_specific' => $cloudSpecific ? 1 : 0,
            'all_contacts' => $allContacts ? 1 : 0,
            'all_contact_groups' => $allContactGroups ? 1 : 0,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function insertDataset(int $ruleId, bool $allServiceGroups = false, bool $activated = true): int
    {
        $name = 'dataset-' . Uuid::v4()->toRfc4122();
        $this->connection->insert('acl_resources', [
            'acl_res_name' => $name,
            'acl_res_alias' => $name,
            'acl_res_activate' => $activated ? '1' : '0',
            'cloud_specific' => 1,
            'all_servicegroups' => $allServiceGroups ? '1' : '0',
        ]);
        $datasetId = (int) $this->connection->lastInsertId();
        $this->connection->insert('acl_res_group_relations', ['acl_res_id' => $datasetId, 'acl_group_id' => $ruleId]);

        return $datasetId;
    }

    private function linkToServiceGroup(int $datasetId, int $serviceGroupId): void
    {
        $this->connection->insert('acl_resources_sg_relations', ['acl_res_id' => $datasetId, 'sg_id' => $serviceGroupId]);
    }

    private function insertContact(): int
    {
        $alias = 'contact-' . Uuid::v4()->toRfc4122();
        $this->connection->insert('contact', ['contact_name' => $alias, 'contact_alias' => $alias, 'contact_activate' => '1']);

        return (int) $this->connection->lastInsertId();
    }

    private function insertContactGroup(int $contactId): int
    {
        $name = 'cg-' . Uuid::v4()->toRfc4122();
        $this->connection->insert('contactgroup', ['cg_name' => $name, 'cg_alias' => $name, 'cg_activate' => '1']);
        $contactGroupId = (int) $this->connection->lastInsertId();
        $this->connection->insert('contactgroup_contact_relation', ['contactgroup_cg_id' => $contactGroupId, 'contact_contact_id' => $contactId]);

        return $contactGroupId;
    }
}
