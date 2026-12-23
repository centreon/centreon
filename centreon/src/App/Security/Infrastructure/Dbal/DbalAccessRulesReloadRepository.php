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

use App\Security\Domain\Aggregate\ConnectedUser;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Repository\AccessRulesReloadRepository;
use App\Shared\Domain\Collection;
use App\Shared\Infrastructure\Dbal\DbalRepository;
use App\Shared\Infrastructure\TransformerInterface;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @phpstan-type RowTypeAlias = array{
 *   contact_id: int|string,
 *   contact_name: string|null,
 *   sessions_count: int|string,
 *   last_activity: int|string|null,
 *   is_reload_pending: int|string,
 * }
 */
final readonly class DbalAccessRulesReloadRepository extends DbalRepository implements AccessRulesReloadRepository
{
    /**
     * @param TransformerInterface<RowTypeAlias, ConnectedUser> $transformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
        #[Autowire(service: ConnectedUserTransformer::class)]
        private TransformerInterface $transformer,
    ) {
    }

    public function findConnectedUsers(): Collection
    {
        /** @var list<RowTypeAlias> $rows */
        $rows = $this->connection->createQueryBuilder()
            ->select(
                'c.contact_id',
                'c.contact_name',
                'COUNT(s.id) AS sessions_count',
                'MAX(s.last_reload) AS last_activity',
                "MAX(s.update_acl = '1') AS is_reload_pending",
            )
            ->from('session', 's')
            ->innerJoin('s', 'contact', 'c', 'c.contact_id = s.user_id')
            ->where("c.contact_admin = '0'")
            ->groupBy('c.contact_id', 'c.contact_name')
            ->orderBy('c.contact_name')
            ->addOrderBy('c.contact_id')
            ->executeQuery()
            ->fetchAllAssociative();

        return new Collection(array_map($this->transformer->transform(...), $rows), ConnectedUser::class);
    }

    public function requestResourcesComputation(): void
    {
        $this->connection->executeStatement("UPDATE acl_resources SET changed = '1'");
    }

    public function refreshSessions(?Collection $userIds): void
    {
        $qb = $this->connection->createQueryBuilder()
            ->update('session')
            ->set('update_acl', "'1'");

        if ($userIds instanceof Collection) {
            $ids = array_map(static fn (UserId $id): int => $id->value, $userIds->toArray());
            $qb->where($qb->expr()->in('user_id', ':ids'))
                ->setParameter('ids', array_values($ids), ArrayParameterType::INTEGER);
        }

        $qb->executeStatement();
    }
}
