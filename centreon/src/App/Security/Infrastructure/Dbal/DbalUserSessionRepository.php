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
use App\Security\Domain\Model\Session\UserSession;
use App\Security\Domain\Repository\UserSessionRepository;
use App\Shared\Domain\Collection;
use App\Shared\Infrastructure\Dbal\DbalRepository;
use App\Shared\Infrastructure\TransformerInterface;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * A web session is a `session` row, whose `session_id` is also the token of a `security_authentication_tokens`
 * row: the new API authenticates the session cookie through that token, the legacy pages through the row. A session
 * opened by the legacy pages alone (autologin, generateImage.php) has a row and no token.
 *
 * @phpstan-import-type UserSessionRowTypeAlias from UserSessionTransformer
 */
final readonly class DbalUserSessionRepository extends DbalRepository implements UserSessionRepository
{
    /**
     * @param TransformerInterface<UserSessionRowTypeAlias, UserSession> $transformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
        #[Autowire(service: UserSessionTransformer::class)]
        private TransformerInterface $transformer,
        #[Autowire(env: 'bool:default::IS_CLOUD_PLATFORM')]
        private bool $isCloudPlatform,
    ) {
    }

    public function findAll(): Collection
    {
        $queryBuilder = $this->connection->createQueryBuilder()
            ->select(
                's.id',
                's.ip_address',
                's.last_reload',
                't.topology_page',
                't.topology_name',
                't.topology_url',
                't.topology_url_opt',
                't.is_react',
                'c.contact_id',
                'c.contact_name',
                'c.contact_admin',
                'c.contact_activate',
                'c.contact_auth_type',
                'c.contact_ldap_last_sync',
            )
            ->from('session', 's')
            ->innerJoin('s', 'contact', 'c', 'c.contact_id = s.user_id')
            ->leftJoin('s', 'topology', 't', 't.topology_page = s.current_page')
            // administrators after the other users of the same name, then sessions oldest first
            ->orderBy('c.contact_name')
            ->addOrderBy('c.contact_admin')
            ->addOrderBy('s.id');

        /** @var list<UserSessionRowTypeAlias> $rows */
        $rows = CloudAdminColumn::addTo($queryBuilder, 'c.`contact_id`', $this->isCloudPlatform)
            ->executeQuery()
            ->fetchAllAssociative();

        return new Collection(
            array_map($this->transformer->transform(...), $rows),
            UserSession::class,
        );
    }

    public function deleteByUser(UserId $userId): int
    {
        $parameters = ['userId' => $userId->value];

        // Deleting the provider tokens of the sessions cascades to their authentication tokens: neither the session
        // cookie nor the session id sent as an API token authenticates any more. API tokens have no session: they stay.
        $this->connection->executeStatement(
            <<<'SQL'
                DELETE st
                FROM `security_token` st
                INNER JOIN `security_authentication_tokens` sat
                    ON st.`id` IN (sat.`provider_token_id`, sat.`provider_token_refresh_id`)
                INNER JOIN `session` s
                    ON s.`session_id` = sat.`token` AND s.`user_id` = sat.`user_id`
                WHERE s.`user_id` = :userId
                SQL,
            $parameters,
        );
        // an authentication token without a provider token (provider_token_id NULL) is out of the cascade's reach
        $this->connection->executeStatement(
            <<<'SQL'
                DELETE sat
                FROM `security_authentication_tokens` sat
                INNER JOIN `session` s
                    ON s.`session_id` = sat.`token` AND s.`user_id` = sat.`user_id`
                WHERE s.`user_id` = :userId
                SQL,
            $parameters,
        );

        // the session row is what the legacy pages and the internal API check
        return (int) $this->connection->executeStatement('DELETE FROM `session` WHERE `user_id` = :userId', $parameters);
    }
}
