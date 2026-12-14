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

use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceChoice\ServiceChoice;
use App\MonitoringConfiguration\Domain\Repository\Criteria\ServiceChoiceCriteria;
use App\MonitoringConfiguration\Infrastructure\Dbal\DbalServiceChoiceRepository;
use App\MonitoringConfiguration\Infrastructure\Dbal\ServiceChoiceTransformer;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\Paginator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;
use Webmozart\Assert\Assert;

final class DbalServiceChoiceRepositoryTest extends KernelTestCase
{
    private Connection $connection;

    private DbalServiceChoiceRepository $repository;

    private FakeResourceAccessRepository $resourceAccess;

    private string $realTimeDatabaseName;

    private string $tag;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        /** @var Connection $realTimeConnection */
        $realTimeConnection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $realTimeDatabaseName = $realTimeConnection->getDatabase();
        Assert::stringNotEmpty($realTimeDatabaseName);
        $this->realTimeDatabaseName = $realTimeDatabaseName;

        $this->resourceAccess = new FakeResourceAccessRepository();
        $this->repository = new DbalServiceChoiceRepository(
            $this->connection,
            new ServiceChoiceTransformer(),
            new AccessScopeResolver($this->resourceAccess),
            $this->realTimeDatabaseName,
        );

        $this->tag = Uuid::v4()->toRfc4122();
    }

    public function testItOffersTheRegularServicesOfRegularHostsEnabledOrNotByHostThenServiceName(): void
    {
        $webId = $this->insertHost("web-{$this->tag}", activate: '0');
        $dbId = $this->insertHost("db-{$this->tag}");
        $this->link($webId, $this->insertService('Ping', activate: '0'));
        $this->link($webId, $this->insertService('HTTP'));
        $this->link($dbId, $this->insertService('Swap'));
        // neither a host template, a service template, a meta or anomaly-detection service, nor a nameless one
        $this->link($this->insertHost("tpl-{$this->tag}", register: '0'), $this->insertService('Disk'));
        $this->link($dbId, $this->insertService('generic-service', register: '0'));
        $this->link($dbId, $this->insertService('meta', register: '2'));
        $this->link($dbId, $this->insertService('anomaly', register: '3'));
        $this->link($dbId, $this->insertService(null));
        $this->link($dbId, $this->insertService('  '));

        self::assertSame(
            ["db-{$this->tag} / Swap", "web-{$this->tag} / HTTP", "web-{$this->tag} / Ping"],
            $this->labels($this->repository->findAll($this->criteria()->withHostOrServiceName($this->tag))),
        );
    }

    public function testAServiceIsOfferedOnceOnItsLowestHost(): void
    {
        $webId = $this->insertHost("web-{$this->tag}");
        $dbId = $this->insertHost("db-{$this->tag}");
        $pingId = $this->insertService('Ping');
        $this->link($dbId, $pingId);
        $this->link($webId, $pingId);
        $this->link($webId, $pingId);
        // a host group link offers nothing, and does not keep a direct host link from being offered
        $this->connection->insert('hostgroup', ['hg_name' => "hg-{$this->tag}", 'hg_alias' => "hg-{$this->tag}"]);
        $hostGroupId = (int) $this->connection->lastInsertId();
        $this->connection->insert('host_service_relation', ['hostgroup_hg_id' => $hostGroupId, 'service_service_id' => $this->insertService("hg-{$this->tag}")]);
        $httpId = $this->insertService('HTTP');
        $this->link($dbId, $httpId);
        $this->connection->insert('host_service_relation', ['hostgroup_hg_id' => $hostGroupId, 'service_service_id' => $httpId]);

        $criteria = $this->criteria()->withHostOrServiceName($this->tag);

        $firstPage = $this->repository->findAll($criteria->withPagination(new Pagination(1, 1)));

        self::assertSame(["db-{$this->tag} / HTTP"], $this->labels($firstPage));
        self::assertSame(["web-{$this->tag} / Ping"], $this->labels($this->repository->findAll($criteria->withPagination(new Pagination(2, 1)))));
        self::assertSame(2, $this->totalItems($firstPage));
    }

    public function testAServiceIsOfferedOnItsLowestNamedHost(): void
    {
        $pingId = $this->insertService("Ping-{$this->tag}");
        $this->link($this->insertHost(null), $pingId);
        $this->link($this->insertHost(''), $pingId);
        $this->link($this->insertHost('   '), $pingId);
        $this->link($this->insertHost("web-{$this->tag}"), $pingId);
        // a service on nameless or blank hosts only is not offered
        $httpId = $this->insertService("HTTP-{$this->tag}");
        $this->link($this->insertHost(null), $httpId);
        $this->link($this->insertHost(''), $httpId);
        $this->link($this->insertHost('   '), $httpId);
        $criteria = $this->criteria()->withHostOrServiceName($this->tag);

        self::assertSame(["web-{$this->tag} / Ping-{$this->tag}"], $this->labels($this->repository->findAll($criteria)));
        self::assertSame(1, $this->totalItems($this->repository->findAll($criteria->withPagination(new Pagination(1, 10)))));
    }

    public function testAServiceIsOfferedOnItsRegularHostEvenWhenALowerHostTemplateCarriesIt(): void
    {
        $pingId = $this->insertService("Ping-{$this->tag}");
        // the template has the lower id: picking the lowest link before keeping regular hosts would lose the service
        $this->link($this->insertHost("tpl-{$this->tag}", register: '0'), $pingId);
        $webId = $this->insertHost("web-{$this->tag}");
        $this->link($webId, $pingId);

        $choices = $this->repository->findAll($this->criteria()->withHostOrServiceName($this->tag));

        self::assertSame(["web-{$this->tag} / Ping-{$this->tag}"], $this->labels($choices));
    }

    public function testTheSearchMatchesOnlyTheHostTheServiceIsOfferedOn(): void
    {
        $webId = $this->insertHost("web-{$this->tag}");
        $dbId = $this->insertHost("db-{$this->tag}");
        $pingId = $this->insertService('Ping');
        $this->link($webId, $pingId);
        $this->link($dbId, $pingId);

        self::assertSame([], $this->labels($this->repository->findAll($this->criteria()->withHostOrServiceName("db-{$this->tag}"))));
        self::assertSame(["web-{$this->tag} / Ping"], $this->labels($this->repository->findAll($this->criteria()->withHostOrServiceName("web-{$this->tag}"))));
    }

    public function testARestrictedActorSearchesOnlyTheHostTheServiceIsOfferedToThemOn(): void
    {
        $webId = $this->insertHost("web-{$this->tag}");
        $dbId = $this->insertHost("db-{$this->tag}");
        $pingId = $this->insertService('Ping');
        $this->link($webId, $pingId);
        $this->link($dbId, $pingId);
        $this->resourceAccess->activeAccessGroupIds = new Collection([new AccessGroupId(910001)], AccessGroupId::class);
        $this->grant(910001, $dbId, $pingId);
        $actor = TestActingUsers::restricted(7);

        self::assertSame([], $this->labels($this->repository->findAll(ServiceChoiceCriteria::forActor($actor)->withHostOrServiceName("web-{$this->tag}"))));
        self::assertSame(["db-{$this->tag} / Ping"], $this->labels($this->repository->findAll(ServiceChoiceCriteria::forActor($actor)->withHostOrServiceName("db-{$this->tag}"))));
    }

    public function testTheSearchMatchesTheHostOrTheServiceNameAndTakesWildcardsLiterally(): void
    {
        $hostId = $this->insertHost("{$this->tag}-50%");
        $otherHostId = $this->insertHost("{$this->tag}-500");
        $this->link($hostId, $this->insertService('Ping'));
        $this->link($otherHostId, $this->insertService('Ping'));
        $this->link($otherHostId, $this->insertService("{$this->tag}-a_b"));
        $this->link($otherHostId, $this->insertService("{$this->tag}-axb"));
        $this->link($otherHostId, $this->insertService("{$this->tag}-c\\d"));
        $this->link($otherHostId, $this->insertService("{$this->tag}-cd"));

        self::assertSame(["{$this->tag}-50% / Ping"], $this->labels($this->repository->findAll($this->criteria()->withHostOrServiceName("{$this->tag}-50%"))));
        self::assertSame(["{$this->tag}-500 / {$this->tag}-a_b"], $this->labels($this->repository->findAll($this->criteria()->withHostOrServiceName("{$this->tag}-a_b"))));
        self::assertSame(["{$this->tag}-500 / {$this->tag}-c\\d"], $this->labels($this->repository->findAll($this->criteria()->withHostOrServiceName("{$this->tag}-c\\d"))));
    }

    public function testARestrictedActorIsOfferedOnlyThePairsGrantedToTheirAccessGroups(): void
    {
        $webId = $this->insertHost("web-{$this->tag}");
        $dbId = $this->insertHost("db-{$this->tag}");
        $pingId = $this->insertService('Ping');
        $httpId = $this->insertService('HTTP');
        $this->link($webId, $pingId);
        $this->link($webId, $httpId);
        $this->link($dbId, $pingId);
        $this->resourceAccess->activeAccessGroupIds = new Collection([new AccessGroupId(910001), new AccessGroupId(910002)], AccessGroupId::class);
        $this->grant(910001, $webId, $pingId);
        $this->grant(910002, $webId, $pingId);
        // the same service on another host, granted to another group only
        $this->grant(910003, $dbId, $pingId);

        $criteria = ServiceChoiceCriteria::forActor(TestActingUsers::restricted(7))->withHostOrServiceName($this->tag);

        self::assertSame(["web-{$this->tag} / Ping"], $this->labels($this->repository->findAll($criteria)));
        self::assertSame(1, $this->totalItems($this->repository->findAll($criteria->withPagination(new Pagination(1, 10)))));
    }

    public function testARestrictedActorIsOfferedAServiceOnItsLowestHostTheyCanSee(): void
    {
        $webId = $this->insertHost("web-{$this->tag}");
        $dbId = $this->insertHost("db-{$this->tag}");
        $pingId = $this->insertService('Ping');
        $this->link($webId, $pingId);
        $this->link($dbId, $pingId);
        $this->resourceAccess->activeAccessGroupIds = new Collection([new AccessGroupId(910001)], AccessGroupId::class);
        $this->grant(910001, $dbId, $pingId);

        $choices = $this->repository->findAll(ServiceChoiceCriteria::forActor(TestActingUsers::restricted(7))->withHostOrServiceName($this->tag));

        self::assertSame(["db-{$this->tag} / Ping"], $this->labels($choices));
    }

    public function testARestrictedActorWithoutAccessGroupIsOfferedNothing(): void
    {
        $hostId = $this->insertHost("web-{$this->tag}");
        $serviceId = $this->insertService('Ping');
        $this->link($hostId, $serviceId);
        $this->grant(910001, $hostId, $serviceId);

        $criteria = ServiceChoiceCriteria::forActor(TestActingUsers::restricted(7))->withPagination(new Pagination(1, 10));

        $choices = $this->repository->findAll($criteria);

        self::assertCount(0, $choices);
        self::assertSame(0, $this->totalItems($choices));
    }

    public function testAnUnrestrictedActorIsOfferedEveryPairWithoutAnyLookup(): void
    {
        $hostId = $this->insertHost("web-{$this->tag}");
        $this->link($hostId, $this->insertService('Ping'));

        $choices = $this->repository->findAll($this->criteria()->withHostOrServiceName($this->tag));

        self::assertSame(["web-{$this->tag} / Ping"], $this->labels($choices));
        self::assertNotInstanceOf(Paginator::class, $choices);
        self::assertArrayNotHasKey('findServiceAccessGroupScope', $this->resourceAccess->lookups);
    }

    public function testTheServiceIdsFilterKeepsTheOfferedServicesAmongThemOnTheirOfferedHost(): void
    {
        $webId = $this->insertHost("web-{$this->tag}");
        $dbId = $this->insertHost("db-{$this->tag}");
        $pingId = $this->insertService('Ping');
        $this->link($dbId, $pingId);
        $this->link($webId, $pingId);
        // a service with a host group link too is offered on its direct host
        $this->connection->insert('hostgroup', ['hg_name' => "hg-{$this->tag}", 'hg_alias' => "hg-{$this->tag}"]);
        $hostGroupId = (int) $this->connection->lastInsertId();
        $httpId = $this->insertService('HTTP');
        $this->link($webId, $httpId);
        $this->connection->insert('host_service_relation', ['hostgroup_hg_id' => $hostGroupId, 'service_service_id' => $httpId]);
        $hostGroupOnlyId = $this->insertService('Disk');
        $this->connection->insert('host_service_relation', ['hostgroup_hg_id' => $hostGroupId, 'service_service_id' => $hostGroupOnlyId]);
        $unlistedId = $this->insertService('Load');
        $this->link($webId, $unlistedId);

        $choices = $this->repository->findAll($this->criteria()->withServiceIds($this->serviceIds($pingId, $httpId, $hostGroupOnlyId)));

        $offered = [];
        foreach ($choices as $choice) {
            $offered[$choice->id->value] = $choice->hostId->value;
        }
        ksort($offered);
        self::assertSame([$pingId => min($webId, $dbId), $httpId => $webId], $offered);
    }

    public function testTheServiceIdsFilterKeepsTheActorsScope(): void
    {
        $webId = $this->insertHost("web-{$this->tag}");
        $dbId = $this->insertHost("db-{$this->tag}");
        $pingId = $this->insertService('Ping');
        $httpId = $this->insertService('HTTP');
        $this->link($webId, $pingId);
        $this->link($dbId, $pingId);
        $this->link($webId, $httpId);
        $this->resourceAccess->activeAccessGroupIds = new Collection([new AccessGroupId(910001)], AccessGroupId::class);
        $this->grant(910001, max($webId, $dbId), $pingId);

        $choices = $this->repository->findAll(
            ServiceChoiceCriteria::forActor(TestActingUsers::restricted(7))->withServiceIds($this->serviceIds($pingId, $httpId)),
        );

        $offered = [];
        foreach ($choices as $choice) {
            $offered[] = [$choice->id->value, $choice->hostId->value];
        }
        self::assertSame([[$pingId, max($webId, $dbId)]], $offered);
    }

    public function testAnEmptyServiceIdsFilterOffersNothing(): void
    {
        $this->link($this->insertHost("web-{$this->tag}"), $this->insertService('Ping'));

        self::assertCount(0, $this->repository->findAll($this->criteria()->withServiceIds($this->serviceIds())));
    }

    /**
     * @return Collection<ServiceId>
     */
    private function serviceIds(int ...$ids): Collection
    {
        return new Collection(array_map(static fn (int $id): ServiceId => new ServiceId($id), $ids), ServiceId::class);
    }

    private function criteria(): ServiceChoiceCriteria
    {
        return ServiceChoiceCriteria::forActor(TestActingUsers::unrestricted());
    }

    /**
     * @param iterable<ServiceChoice> $choices
     *
     * @return list<string>
     */
    private function labels(iterable $choices): array
    {
        $labels = [];
        foreach ($choices as $choice) {
            $labels[] = "{$choice->hostName} / {$choice->name}";
        }

        return $labels;
    }

    /**
     * @param \IteratorAggregate<int, ServiceChoice>&\Countable $choices
     */
    private function totalItems(\IteratorAggregate&\Countable $choices): int
    {
        self::assertInstanceOf(Paginator::class, $choices);

        return $choices->getTotalItems();
    }

    private function insertHost(?string $name, string $register = '1', string $activate = '1'): int
    {
        $this->connection->insert('host', ['host_name' => $name, 'host_register' => $register, 'host_activate' => $activate]);

        return (int) $this->connection->lastInsertId();
    }

    private function insertService(?string $description, string $register = '1', string $activate = '1'): int
    {
        $this->connection->insert('service', ['service_description' => $description, 'service_register' => $register, 'service_activate' => $activate]);

        return (int) $this->connection->lastInsertId();
    }

    private function link(int $hostId, int $serviceId): void
    {
        $this->connection->insert('host_service_relation', ['host_host_id' => $hostId, 'service_service_id' => $serviceId]);
    }

    private function grant(int $groupId, int $hostId, int $serviceId): void
    {
        // Written through the configuration connection, so the row is rolled back with the test.
        $this->connection->executeStatement(
            sprintf(
                'INSERT INTO %s.centreon_acl (group_id, host_id, service_id) VALUES (:groupId, :hostId, :serviceId)',
                $this->connection->quoteSingleIdentifier($this->realTimeDatabaseName),
            ),
            ['groupId' => $groupId, 'hostId' => $hostId, 'serviceId' => $serviceId],
        );
    }
}
