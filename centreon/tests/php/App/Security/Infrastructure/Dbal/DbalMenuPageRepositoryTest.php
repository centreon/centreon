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

use App\Security\Domain\Aggregate\MenuPage;
use App\Security\Infrastructure\Dbal\DbalMenuPageRepository;
use App\Security\Infrastructure\FeatureCheckerInterface;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalMenuPageRepositoryTest extends KernelTestCase
{
    private Connection $connection;

    private DbalMenuPageRepository $repository;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        $featureChecker = new class () implements FeatureCheckerInterface {
            public function isEnabled(string $feature): bool
            {
                return $feature === 'enabled';
            }
        };
        $this->repository = new DbalMenuPageRepository($connection, $featureChecker);
    }

    public function testItLeavesOutThePagesOfADisabledFeatureOnly(): void
    {
        $enabled = $this->insertPage(50291, 91, 1, 'enabled');
        $disabled = $this->insertPage(50292, 91, 2, 'disabled');

        self::assertSame([$enabled], $this->listed($enabled, $disabled));
        self::assertEqualsCanonicalizing([$enabled, $disabled], $this->repository->findExistingIds([$enabled, $disabled, 999999]));
    }

    public function testTheSiblingsAreInTheOrderOfTheMenu(): void
    {
        $nextGroup = $this->insertPage(50290, 92, 1);
        $second = $this->insertPage(50291, 91, 2);
        $sameOrder = $this->insertPage(50293, 91, 2);
        $first = $this->insertPage(50294, 91, 1);

        self::assertSame([$first, $second, $sameOrder, $nextGroup], $this->listed($nextGroup, $second, $sameOrder, $first));
    }

    private function insertPage(int $page, int $group, int $order, ?string $feature = null): int
    {
        $this->connection->insert('topology', [
            'topology_name' => "Page {$page}",
            'topology_parent' => 502,
            'topology_page' => $page,
            'topology_group' => $group,
            'topology_order' => $order,
            'topology_feature_flag' => $feature,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @return list<int> those of the given ids that are listed, in the order of the list
     */
    private function listed(int ...$ids): array
    {
        $listed = array_map(static fn (MenuPage $page): int => $page->id, $this->repository->findAll()->toArray());

        return array_values(array_intersect($listed, $ids));
    }
}
