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

use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceName;
use App\MonitoringConfiguration\Infrastructure\Dbal\DbalServiceRepository;
use App\MonitoringConfiguration\Infrastructure\Dbal\ServiceNotificationColumnsTransformer;
use App\MonitoringConfiguration\Infrastructure\Dbal\ServiceStalkingOptionsColumnTransformer;
use App\MonitoringConfiguration\Infrastructure\Dbal\ServiceTransformer;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;
use Webmozart\Assert\Assert;

/**
 * The (host, service) pairs another aggregate references, and the service names it shows.
 */
final class DbalServiceRepositoryPairsTest extends KernelTestCase
{
    private Connection $connection;

    private DbalServiceRepository $repository;

    private string $realTimeDatabaseName;

    private FakeResourceAccessRepository $resourceAccess;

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
        $this->repository = new DbalServiceRepository(
            $this->connection,
            new ServiceTransformer(),
            new ServiceNotificationColumnsTransformer(),
            new ServiceStalkingOptionsColumnTransformer(),
            new AccessScopeResolver($this->resourceAccess),
            $this->realTimeDatabaseName,
        );
    }

    public function testAnUnrestrictedActorSeesEveryPairWithoutAnyLookup(): void
    {
        $pairs = $this->pairs([1, 2], [3, 4]);

        self::assertSame($pairs, $this->repository->findVisiblePairs($pairs, TestActingUsers::unrestricted()));
        self::assertArrayNotHasKey('findServiceAccessGroupScope', $this->resourceAccess->lookups);
    }

    public function testARestrictedActorSeesThePairsTheirAccessGroupsAreGranted(): void
    {
        $this->resourceAccess->activeAccessGroupIds = new Collection([new AccessGroupId(910001), new AccessGroupId(910002)], AccessGroupId::class);
        $this->grant(910001, 920001, 930001);
        $this->grant(910002, 920002, 930002);
        // the same service on another host, and a pair granted to another group only
        $this->grant(910001, 920002, 930003);
        $this->grant(910003, 920001, 930002);

        $visible = $this->repository->findVisiblePairs(
            $this->pairs([920002, 930002], [920001, 930002], [920001, 930001], [920001, 930003]),
            TestActingUsers::restricted(7),
        );

        self::assertSame([[920002, 930002], [920001, 930001]], $this->values($visible));
    }

    public function testARestrictedActorWithoutAccessGroupSeesNoPair(): void
    {
        $this->grant(910001, 920001, 930001);

        self::assertSame([], $this->values($this->repository->findVisiblePairs($this->pairs([920001, 930001]), TestActingUsers::restricted(7))));
    }

    public function testFindNamesByIdsNamesTheRegularServicesOnly(): void
    {
        $serviceId = $this->insertService('HTTP', '1');
        $templateId = $this->insertService('generic-active-service', '0');
        $blankId = $this->insertService('  ', '1');
        $namelessId = $this->insertService(null, '1');

        $names = $this->repository->findNamesByIds(new Collection(
            array_map(static fn (int $id): ServiceId => new ServiceId($id), [$serviceId, $templateId, $blankId, $namelessId, $namelessId + 1000000]),
            ServiceId::class,
        ));

        self::assertSame([$serviceId => 'HTTP'], array_map(static fn (ServiceName $name): string => $name->value, $names->toArray()));
    }

    public function testFindNamesByIdsWithoutIdsIsEmpty(): void
    {
        self::assertCount(0, $this->repository->findNamesByIds(new Collection([], ServiceId::class)));
    }

    /**
     * @param array{int, int} ...$pairs host id, service id
     *
     * @return Collection<HostServicePair>
     */
    private function pairs(array ...$pairs): Collection
    {
        return new Collection(
            array_map(static fn (array $pair): HostServicePair => new HostServicePair(new HostId($pair[0]), new ServiceId($pair[1])), $pairs),
            HostServicePair::class,
        );
    }

    /**
     * @param Collection<HostServicePair> $pairs
     *
     * @return list<array{int, int}>
     */
    private function values(Collection $pairs): array
    {
        return array_values(array_map(static fn (HostServicePair $pair): array => [$pair->hostId->value, $pair->serviceId->value], $pairs->toArray()));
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

    private function insertService(?string $description, string $register): int
    {
        $this->connection->insert('service', ['service_description' => $description, 'service_register' => $register]);

        return (int) $this->connection->lastInsertId();
    }
}
