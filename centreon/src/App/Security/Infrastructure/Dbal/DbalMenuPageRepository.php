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

namespace App\Security\Infrastructure\Dbal;

use App\Security\Domain\Aggregate\MenuPage;
use App\Security\Domain\Repository\MenuPageRepository;
use App\Security\Infrastructure\Legacy\LegacyFeatureChecker;
use App\Shared\Domain\Collection;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The menu is the `topology` table: a row with a `topology_page` is an entry, whose `topology_parent` is the page of
 * another one; a row without is the title of a section, for the entries of the same parent and `topology_group`.
 */
final readonly class DbalMenuPageRepository implements MenuPageRepository
{
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
        private LegacyFeatureChecker $featureChecker,
    ) {
    }

    public function findAll(): Collection
    {
        /** @var list<array{topology_id: int|string, topology_name: string|null, topology_parent: int|string|null, topology_page: int|string|null, topology_group: int|string|null, topology_feature_flag: string|null, readonly: string}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT topology_id, topology_name, topology_parent, topology_page, topology_group, topology_feature_flag, readonly
                FROM topology
                ORDER BY topology_group, topology_order, topology_page, topology_id
                SQL,
        );

        $entries = [];
        $sections = [];
        foreach ($rows as $row) {
            $parent = (int) $row['topology_parent'];
            if ($row['topology_page'] === null) {
                $sections[$parent][(int) $row['topology_group']] = (string) $row['topology_name'];
            } elseif ($this->isAvailable($row['topology_feature_flag'])) {
                $entries[$parent][] = $row;
            }
        }

        $pages = [];
        $addChildren = static function (int $parentPage, ?int $parentId) use (&$addChildren, &$pages, $entries, $sections): void {
            foreach ($entries[$parentPage] ?? [] as $row) {
                $id = (int) $row['topology_id'];
                if (isset($pages[$id])) {
                    continue;
                }

                $pages[$id] = new MenuPage(
                    id: $id,
                    name: (string) $row['topology_name'],
                    parentId: $parentId,
                    section: $sections[$parentPage][(int) $row['topology_group']] ?? null,
                    // '1' tells that the page has no separate right to only read.
                    hasReadOnlyRight: $row['readonly'] === '0',
                );
                $addChildren((int) $row['topology_page'], $id);
            }
        };
        $addChildren(0, null);

        return new Collection(array_values($pages), MenuPage::class);
    }

    public function findExistingIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $found = $this->connection->fetchFirstColumn(
            'SELECT topology_id FROM topology WHERE topology_page IS NOT NULL AND topology_id IN (?)',
            [$ids],
            [ArrayParameterType::INTEGER],
        );

        return array_values(array_intersect($ids, array_map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, $found)));
    }

    private function isAvailable(?string $feature): bool
    {
        return $feature === null || $feature === '' || $this->featureChecker->isEnabled($feature);
    }
}
