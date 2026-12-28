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

namespace App\MonitoringConfiguration\Infrastructure\Dbal;

use App\MonitoringConfiguration\Domain\Model\AgentConfiguration\AgentTokenReference;
use App\MonitoringConfiguration\Domain\Repository\AgentTokenRepository;
use App\Security\Domain\Aggregate\UserId;
use App\Shared\Domain\Collection;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class DbalAgentTokenRepository implements AgentTokenRepository
{
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
    ) {
    }

    public function findUsable(Collection $references, \DateTimeImmutable $moment): Collection
    {
        if (count($references) === 0) {
            return new Collection([], AgentTokenReference::class);
        }

        $names = array_values(array_map(static fn (AgentTokenReference $reference): string => $reference->name, $references->toArray()));

        $qb = $this->connection->createQueryBuilder();
        $qb->select('token_name', 'creator_id')
            ->from('authentication_tokens')
            ->where("type = 'cma'")
            ->andWhere('is_revoked = 0')
            ->andWhere('(expiration_date IS NULL OR expiration_date >= ' . $qb->createNamedParameter($moment->getTimestamp(), ParameterType::INTEGER) . ')')
            ->andWhere('creator_id IS NOT NULL')
            ->andWhere($qb->expr()->in('token_name', $qb->createNamedParameter($names, ArrayParameterType::STRING)));

        /** @var list<array{token_name: string, creator_id: int}> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();
        $usable = array_map(
            static fn (array $row): AgentTokenReference => new AgentTokenReference($row['token_name'], new UserId($row['creator_id'])),
            $rows,
        );

        return new Collection(
            array_values(array_filter(
                $references->toArray(),
                static fn (AgentTokenReference $reference): bool => array_any($usable, $reference->equals(...)),
            )),
            AgentTokenReference::class,
        );
    }
}
