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

namespace Tests\www\class\Double;

use Adaptation\Database\Connection\Collection\QueryParameters;
use Adaptation\Database\Connection\ValueObject\QueryParameter;
use Adaptation\Database\ExpressionBuilder\Adapter\Dbal\DbalExpressionBuilderAdapter;
use Adaptation\Database\ExpressionBuilder\ExpressionBuilderInterface;
use Adaptation\Database\QueryBuilder\QueryBuilderInterface;
use CentreonDB;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Query\Expression\ExpressionBuilder;
use Tests\CentreonLegacy\Core\Module\Double\OfflineQueryBuilder;

/**
 * The `session` rows of a configuration database, and the queries the keep-alive sends it: it checks the session,
 * records the browser's activity on its row, then extends its token. The builders run offline: no server is reached.
 */
final class FakeSessionDatabase extends CentreonDB
{
    /** @var array<string, array{last_reload: ?int, ip_address: ?string, current_page: ?int}> by session id */
    public array $sessions = [];

    /** @var list<array{query: string, parameters: array<string, mixed>}> the queries that write, in the order they ran */
    public array $writes = [];

    public function __construct()
    {
    }

    public function addSession(string $sessionId, ?int $currentPage): void
    {
        $this->sessions[$sessionId] = ['last_reload' => null, 'ip_address' => null, 'current_page' => $currentPage];
    }

    public function createQueryBuilder(): QueryBuilderInterface
    {
        return OfflineQueryBuilder::create();
    }

    public function createExpressionBuilder(): ExpressionBuilderInterface
    {
        return new DbalExpressionBuilderAdapter(
            new ExpressionBuilder(DriverManager::getConnection(['driver' => 'pdo_mysql', 'serverVersion' => '8.4.0']))
        );
    }

    /**
     * Reads a session id, or the session expiration option.
     */
    public function fetchOne(string $query, ?QueryParameters $queryParameters = null): mixed
    {
        $parameters = self::values($queryParameters);
        if (($parameters['optionKey'] ?? null) === 'session_expire') {
            return '120';
        }

        $sessionId = $parameters['sessionId'] ?? null;

        return str_contains($query, 'FROM `session`') && is_string($sessionId) && isset($this->sessions[$sessionId])
            ? $sessionId
            : false;
    }

    public function update(string $query, ?QueryParameters $queryParameters = null): int
    {
        $parameters = self::values($queryParameters);
        $this->writes[] = ['query' => $query, 'parameters' => $parameters];

        $sessionId = $parameters['sessionId'] ?? null;
        if (! str_starts_with($query, 'UPDATE `session` SET') || ! is_string($sessionId) || ! isset($this->sessions[$sessionId])) {
            return 0;
        }

        $this->sessions[$sessionId]['last_reload'] = is_int($parameters['lastReload'] ?? null) ? $parameters['lastReload'] : null;
        $this->sessions[$sessionId]['ip_address'] = is_string($parameters['ipAddress'] ?? null) ? $parameters['ipAddress'] : null;
        if (array_key_exists('currentPage', $parameters)) {
            $this->sessions[$sessionId]['current_page'] = is_int($parameters['currentPage']) ? $parameters['currentPage'] : null;
        }

        return 1;
    }

    /**
     * @return array<string, mixed> each value by its parameter name
     */
    private static function values(?QueryParameters $queryParameters): array
    {
        $values = [];
        /** @var QueryParameter $queryParameter */
        foreach ($queryParameters ?? [] as $queryParameter) {
            $values[$queryParameter->getName()] = $queryParameter->getValue();
        }

        return $values;
    }
}
