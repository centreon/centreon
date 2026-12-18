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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Dbal;

use App\MonitoringConfiguration\Domain\Aggregate\GeoCoordinates;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroup;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupAlias;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupName;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceTemplatePair;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplate\ServiceTemplateId;
use App\MonitoringConfiguration\Infrastructure\Dbal\DbalServiceGroupRepository;
use App\MonitoringConfiguration\Infrastructure\Dbal\ServiceGroupTransformer;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;
use Tests\App\MonitoringConfiguration\Infrastructure\ServiceGroupFixtures;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;
use Webmozart\Assert\Assert;

final class DbalServiceGroupRepositoryUpdateTest extends KernelTestCase
{
    use ServiceGroupFixtures;

    private DbalServiceGroupRepository $repository;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        $this->repository = new DbalServiceGroupRepository($connection, new ServiceGroupTransformer(), new AccessScopeResolver(new FakeResourceAccessRepository()));
        $this->tag = Uuid::v4()->toRfc4122();
    }

    public function testItStoresTheValues(): void
    {
        $id = $this->insertServiceGroupRow('web');
        $group = $this->load($id);

        $group->rename(new ServiceGroupName("db-{$this->tag}"));
        $group->changeAlias(new ServiceGroupAlias('Databases'));
        $group->changeGeoCoordinates(GeoCoordinates::fromString('48.85,2.35'));
        $group->changeComment(null);
        $group->disable();

        $this->repository->update($group);

        self::assertSame(
            ['sg_name' => "db-{$this->tag}", 'sg_alias' => 'Databases', 'sg_comment' => null, 'geo_coords' => '48.85,2.35', 'sg_activate' => '0'],
            $this->connection->fetchAssociative('SELECT sg_name, sg_alias, sg_comment, geo_coords, sg_activate FROM servicegroup WHERE sg_id = ?', [$id]),
        );
    }

    public function testAStoredEmptyValueLeftUnsetStaysAsStored(): void
    {
        $id = $this->insertRow('servicegroup', ['sg_name' => "web-{$this->tag}", 'sg_alias' => '', 'sg_comment' => '', 'geo_coords' => '', 'sg_activate' => '1']);
        $group = $this->load($id);

        $group->disable();

        $this->repository->update($group);

        self::assertSame(
            ['sg_alias' => '', 'sg_comment' => '', 'geo_coords' => '', 'sg_activate' => '0'],
            $this->connection->fetchAssociative('SELECT sg_alias, sg_comment, geo_coords, sg_activate FROM servicegroup WHERE sg_id = ?', [$id]),
        );
    }

    public function testItDeletesEveryCopyOfARowTheGroupLostInsertsTheNewOnesAndLeavesTheOtherRows(): void
    {
        $id = $this->insertServiceGroupRow('web');
        $hostId = $this->insertHost('h');
        $keptId = $this->insertService('kept');
        $lostId = $this->insertService('lost');
        $newId = $this->insertService('new');
        $hostGroupId = $this->insertHostGroup('hg');
        $metaId = $this->insertService('meta', register: '2');
        $hostTemplateId = $this->insertHost('tpl', register: '0');
        $keptTemplateId = $this->insertService('kept-tpl', register: '0');
        $lostTemplateId = $this->insertService('lost-tpl', register: '0');
        $newTemplateId = $this->insertService('new-tpl', register: '0');
        $otherHostId = $this->insertHost('h2');
        $this->linkServiceGroup($id, $hostId, $keptId);
        $this->linkServiceGroup($id, $hostId, $keptId);
        $this->linkServiceGroup($id, $hostId, $lostId);
        $this->linkServiceGroup($id, $hostId, $lostId);
        $this->linkServiceGroup($id, $otherHostId, $lostId);
        $this->linkServiceGroup($id, null, $keptId, $hostGroupId);
        $this->linkServiceGroup($id, $hostId, $metaId);
        $this->linkServiceGroup($id, $hostId, $keptTemplateId);
        $this->linkServiceGroup($id, $hostTemplateId, $keptTemplateId);
        $this->linkServiceGroup($id, $hostTemplateId, $lostTemplateId);
        $group = $this->load($id);

        $group->replaceServices(new Collection([
            new HostServicePair(new HostId($hostId), new ServiceId($keptId)),
            new HostServicePair(new HostId($hostId), new ServiceId($newId)),
            new HostServicePair(new HostId($otherHostId), new ServiceId($lostId)),
        ], HostServicePair::class));
        $group->replaceServiceTemplates(new Collection([
            new ServiceTemplatePair(new HostTemplateId($hostTemplateId), new ServiceTemplateId($keptTemplateId)),
            new ServiceTemplatePair(new HostTemplateId($hostTemplateId), new ServiceTemplateId($newTemplateId)),
        ], ServiceTemplatePair::class));
        $this->repository->update($group);

        self::assertEquals(
            [
                [$hostId, $keptId, null],
                [$hostId, $keptId, null],
                [$hostId, $newId, null],
                [$hostId, $metaId, null],
                [$hostId, $keptTemplateId, null],
                [$hostTemplateId, $keptTemplateId, null],
                [$hostTemplateId, $newTemplateId, null],
                [$otherHostId, $lostId, null],
                [null, $keptId, $hostGroupId],
            ],
            array_map(
                static fn (array $row): array => array_values($row),
                $this->connection->fetchAllAssociative(
                    'SELECT host_host_id, service_service_id, hostgroup_hg_id FROM servicegroup_relation WHERE servicegroup_sg_id = ?
                     ORDER BY hostgroup_hg_id IS NOT NULL, host_host_id, service_service_id',
                    [$id],
                ),
            ),
        );
    }

    public function testANameIsUsedByAnotherGroupWhateverItsCaseButNotByTheGroupItself(): void
    {
        $id = $this->insertServiceGroupRow('Web');
        $otherId = $this->insertServiceGroupRow('Db');

        self::assertFalse($this->repository->isNameUsedByAnotherGroup(new ServiceGroupName("WEB-{$this->tag}"), new ServiceGroupId($id)));
        self::assertTrue($this->repository->isNameUsedByAnotherGroup(new ServiceGroupName("DB-{$this->tag}"), new ServiceGroupId($id)));
        self::assertFalse($this->repository->isNameUsedByAnotherGroup(new ServiceGroupName("free-{$this->tag}"), new ServiceGroupId($otherId)));
    }

    public function testADisabledGroupGivesItsPollersOnlyWhenDisabledGroupsAreIncluded(): void
    {
        $pollerId = $this->insertPoller();
        $id = $this->insertServiceGroupRow('web', activate: '0');
        $serviceId = $this->insertService('HTTP');
        $this->linkServiceGroup($id, $this->insertHost('h', pollerId: $pollerId), $serviceId);

        self::assertSame([], $this->pollerIdValues($this->repository->findPollerIdsToFlag(new ServiceGroupId($id))));
        self::assertSame([$pollerId], $this->pollerIdValues($this->repository->findPollerIdsToFlagIncludingDisabled(new ServiceGroupId($id))));
    }

    private function load(int $id): ServiceGroup
    {
        $group = $this->repository->findOne(new ServiceGroupId($id), TestActingUsers::unrestricted());
        Assert::isInstanceOf($group, ServiceGroup::class);

        return $group;
    }

    /**
     * @param Collection<PollerId> $pollerIds
     *
     * @return list<int>
     */
    private function pollerIdValues(Collection $pollerIds): array
    {
        return array_values(array_map(static fn (PollerId $id): int => $id->value, $pollerIds->toArray()));
    }
}
