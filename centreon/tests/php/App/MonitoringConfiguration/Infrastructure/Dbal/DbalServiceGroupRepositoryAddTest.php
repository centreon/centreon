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
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroup;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupAlias;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupComment;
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

final class DbalServiceGroupRepositoryAddTest extends KernelTestCase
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

    public function testItStoresTheGroupAndItsRowsAndGivesItItsId(): void
    {
        $hostId = $this->insertHost('h');
        $serviceId = $this->insertService('HTTP');
        $hostTemplateId = $this->insertHost('tpl', register: '0');
        $serviceTemplateId = $this->insertService('generic', register: '0');
        $group = ServiceGroup::create(
            name: new ServiceGroupName("web-{$this->tag}"),
            alias: new ServiceGroupAlias('Web'),
            geoCoordinates: GeoCoordinates::fromString('48.85,2.35'),
            comment: new ServiceGroupComment('Front'),
            isActivated: false,
            services: new Collection([new HostServicePair(new HostId($hostId), new ServiceId($serviceId))], HostServicePair::class),
            serviceTemplates: new Collection([new ServiceTemplatePair(new HostTemplateId($hostTemplateId), new ServiceTemplateId($serviceTemplateId))], ServiceTemplatePair::class),
        );

        $this->repository->add($group);

        $id = $group->id()->value;
        self::assertSame(
            ['sg_name' => "web-{$this->tag}", 'sg_alias' => 'Web', 'sg_comment' => 'Front', 'geo_coords' => '48.85,2.35', 'sg_activate' => '0'],
            $this->connection->fetchAssociative('SELECT sg_name, sg_alias, sg_comment, geo_coords, sg_activate FROM servicegroup WHERE sg_id = ?', [$id]),
        );
        self::assertEquals(
            [[$hostId, $serviceId, null], [$hostTemplateId, $serviceTemplateId, null]],
            array_map(
                static fn (array $row): array => array_values($row),
                $this->connection->fetchAllAssociative(
                    'SELECT host_host_id, service_service_id, hostgroup_hg_id FROM servicegroup_relation WHERE servicegroup_sg_id = ? ORDER BY host_host_id = ?, host_host_id',
                    [$id, $hostTemplateId],
                ),
            ),
        );
    }

    public function testTheUnsetValuesAreStoredNull(): void
    {
        $group = ServiceGroup::create(new ServiceGroupName("bare-{$this->tag}"), new ServiceGroupAlias('Bare'));

        $this->repository->add($group);

        self::assertSame(
            ['sg_comment' => null, 'geo_coords' => null, 'sg_activate' => '1'],
            $this->connection->fetchAssociative('SELECT sg_comment, geo_coords, sg_activate FROM servicegroup WHERE sg_id = ?', [$group->id()->value]),
        );
    }

    public function testANameIsUsedWhateverItsCase(): void
    {
        $this->insertServiceGroupRow('Web');

        self::assertTrue($this->repository->isNameUsed(new ServiceGroupName("WEB-{$this->tag}")));
        self::assertFalse($this->repository->isNameUsed(new ServiceGroupName("web2-{$this->tag}")));
    }
}
