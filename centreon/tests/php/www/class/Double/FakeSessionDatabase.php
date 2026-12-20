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
use CentreonDB;
use CentreonDBStatement;

/**
 * The `session` rows of a configuration database, and the queries the keep-alive sends it: it checks the session,
 * records the browser's activity on its row, then extends its token.
 */
final class FakeSessionDatabase extends CentreonDB
{
    /** @var array<string, array{last_reload: ?int, ip_address: ?string, current_page: ?int}> by session id */
    public array $sessions = [];

    /** @var list<string> the queries that write, in the order they ran */
    public array $writes = [];

    public function __construct()
    {
    }

    public function addSession(string $sessionId, ?int $currentPage): void
    {
        $this->sessions[$sessionId] = ['last_reload' => null, 'ip_address' => null, 'current_page' => $currentPage];
    }

    public function executeStatement(string $query, ?QueryParameters $queryParameters = null): int
    {
        $this->writes[] = $query;
        $parameters = [];
        /** @var QueryParameter $queryParameter */
        foreach ($queryParameters ?? [] as $queryParameter) {
            $parameters[$queryParameter->getName()] = $queryParameter->getValue();
        }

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

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new FakeStatement(function (array $bound) use ($query): array {
            if (str_starts_with($query, 'SELECT `session_id` FROM session')) {
                $sessionId = $bound[':session_id'] ?? null;

                return is_string($sessionId) && isset($this->sessions[$sessionId]) ? [['session_id' => $sessionId]] : [];
            }

            $this->writes[] = $query;

            return [];
        });
    }

    /**
     * Only the session expiration option is read.
     *
     * @param mixed $queryString
     * @param null|mixed $parameters
     */
    public function query($queryString, $parameters = null, ...$parametersArgs): CentreonDBStatement|false
    {
        $statement = new FakeStatement(static fn (): array => [['value' => '120']]);
        $statement->execute();

        return $statement;
    }
}
