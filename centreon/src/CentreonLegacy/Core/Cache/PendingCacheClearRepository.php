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

namespace CentreonLegacy\Core\Cache;

use Adaptation\Database\Connection\Collection\QueryParameters;
use Adaptation\Database\Connection\ValueObject\QueryParameter;
use Core\Common\Domain\Exception\RepositoryException;
use Core\Common\Infrastructure\Repository\DatabaseRepository;

/**
 * A cache clear deferred by a batch of module updates, kept in the options table until it runs.
 */
class PendingCacheClearRepository extends DatabaseRepository
{
    public const string KEY = 'module_cache_clear_pending';

    /**
     * @throws RepositoryException
     */
    public function isPending(): bool
    {
        try {
            return $this->connection->fetchOne(
                $this->connection->createQueryBuilder()
                    ->select('`value`')
                    ->from('`options`')
                    ->where('`key` = :key')
                    ->limit(1)
                    ->getQuery(),
                QueryParameters::create([QueryParameter::string('key', self::KEY)])
            ) !== false;
        } catch (\Throwable $exception) {
            throw new RepositoryException('Cannot read whether a module cache clear is pending', previous: $exception);
        }
    }

    /**
     * @throws RepositoryException
     */
    public function markPending(): void
    {
        try {
            $this->connection->insert(
                'INSERT INTO `options` (`key`, `value`) SELECT :key, :value FROM DUAL'
                . ' WHERE NOT EXISTS (SELECT 1 FROM `options` WHERE `key` = :existing_key)',
                QueryParameters::create([
                    QueryParameter::string('key', self::KEY),
                    QueryParameter::string('value', '1'),
                    QueryParameter::string('existing_key', self::KEY),
                ])
            );
        } catch (\Throwable $exception) {
            throw new RepositoryException('Cannot record the pending module cache clear', previous: $exception);
        }
    }

    /**
     * @throws RepositoryException
     */
    public function forget(): void
    {
        try {
            $this->connection->delete(
                $this->connection->createQueryBuilder()
                    ->delete('`options`')
                    ->where('`key` = :key')
                    ->getQuery(),
                QueryParameters::create([QueryParameter::string('key', self::KEY)])
            );
        } catch (\Throwable $exception) {
            throw new RepositoryException('Cannot forget the pending module cache clear', previous: $exception);
        }
    }
}
