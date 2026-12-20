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

use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Model\Session\SessionUser;
use App\Security\Domain\Repository\SessionUserRepository;
use App\Shared\Infrastructure\Dbal\DbalRepository;
use App\Shared\Infrastructure\TransformerInterface;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @phpstan-import-type SessionUserRowTypeAlias from SessionUserTransformer
 */
final readonly class DbalSessionUserRepository extends DbalRepository implements SessionUserRepository
{
    /**
     * @param TransformerInterface<SessionUserRowTypeAlias, SessionUser> $transformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
        #[Autowire(service: SessionUserTransformer::class)]
        private TransformerInterface $transformer,
        #[Autowire(env: 'bool:default::IS_CLOUD_PLATFORM')]
        private bool $isCloudPlatform,
    ) {
    }

    public function find(UserId $userId): ?SessionUser
    {
        $queryBuilder = $this->connection->createQueryBuilder()
            ->select('c.contact_id', 'c.contact_name', 'c.contact_admin', 'c.contact_activate', 'c.contact_auth_type', 'c.contact_ldap_last_sync')
            ->from('contact', 'c')
            ->where('c.contact_id = :userId')
            ->setParameter('userId', $userId->value);

        /** @var SessionUserRowTypeAlias|false $row */
        $row = CloudAdminColumn::addTo($queryBuilder, 'c.`contact_id`', $this->isCloudPlatform)
            ->executeQuery()
            ->fetchAssociative();

        return $row === false ? null : $this->transformer->transform($row);
    }

    public function requireLdapSynchronization(UserId $userId): void
    {
        // read by the LDAP authentication at the next login, which then resets it
        $this->connection->createQueryBuilder()
            ->update('contact')
            ->set('contact_ldap_required_sync', ':required')
            ->where('contact_id = :userId')
            ->setParameter('required', '1')
            ->setParameter('userId', $userId->value)
            ->executeStatement();
    }
}
