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

use Adaptation\Database\Connection\Collection\QueryParameters;
use Adaptation\Database\Connection\ConnectionInterface;
use Adaptation\Database\Connection\Exception\ConnectionException;
use Adaptation\Database\Connection\ValueObject\QueryParameter;
use Adaptation\Database\ExpressionBuilder\Exception\ExpressionBuilderException;
use Adaptation\Database\QueryBuilder\Exception\QueryBuilderException;

/**
 * Class
 *
 * @class CentreonSession
 */
class CentreonSession
{
    /**
     * @param int $flag
     */
    public static function start($flag = 0): void
    {
        session_start();
        if ($flag) {
            session_write_close();
        }
    }

    /**
     * @return void
     */
    public static function stop(): void
    {
        // destroy the session
        session_unset();
        session_destroy();
    }

    /**
     * @return void
     */
    public static function restart(): void
    {
        static::stop();
        self::start();
        // regenerate the session id value
        session_regenerate_id(true);
    }

    /**
     * Write value in php session and close it
     *
     * @param string $key session attribute
     * @param mixed $value session value to save
     */
    public static function writeSessionClose($key, $value): void
    {
        session_start();
        $_SESSION[$key] = $value;
        session_write_close();
    }

    /**
     * @param mixed $registerVar
     */
    public function unregisterVar($registerVar): void
    {
        unset($_SESSION[$registerVar]);
    }

    /**
     * @param mixed $registerVar
     */
    public function registerVar($registerVar): void
    {
        if (! isset($_SESSION[$registerVar])) {
            $_SESSION[$registerVar] = ${$registerVar};
        }
    }

    /**
     * Check user session status
     *
     * @param string $sessionId Session id to check
     * @param CentreonDB $db
     * @throws PDOException
     * @return bool
     */
    public static function checkSession($sessionId, CentreonDB $db): bool
    {
        if (empty($sessionId)) {
            return false;
        }
        $prepare = $db->prepare('SELECT `session_id` FROM session WHERE `session_id` = :session_id');
        $prepare->bindValue(':session_id', $sessionId, PDO::PARAM_STR);
        $prepare->execute();

        return $prepare->fetch(PDO::FETCH_ASSOC) !== false;
    }

    /**
     * Update session to keep alive
     *
     * @param ConnectionInterface $pearDB
     * @param int|null $currentPage the topology page the browser is on, when the caller knows it
     *
     * @throws ConnectionException
     * @throws QueryBuilderException
     * @throws ExpressionBuilderException
     * @return bool If the session is updated or not
     */
    public function updateSession($pearDB, ?int $currentPage = null): bool
    {
        session_start();

        return self::keepAlive($pearDB, (string) session_id(), $currentPage);
    }

    /**
     * Keeps the session alive: records the browser's activity on it and extends its token. Writes nothing for a
     * session that does not exist, such as one a logout ended.
     *
     * @param ConnectionInterface $db
     * @param string $sessionId
     * @param int|null $currentPage the topology page the browser is on, when the caller knows it
     *
     * @throws ConnectionException
     * @throws QueryBuilderException
     * @throws ExpressionBuilderException
     * @return bool whether the session exists, and was kept alive
     */
    public static function keepAlive(ConnectionInterface $db, string $sessionId, ?int $currentPage = null): bool
    {
        if ($sessionId === '') {
            return false;
        }

        $expressionBuilder = $db->createExpressionBuilder();
        $sessionIdParameters = QueryParameters::create([QueryParameter::string('sessionId', $sessionId)]);
        $existingSessionId = $db->fetchOne(
            $db->createQueryBuilder()
                ->select('`session_id`')
                ->from('`session`')
                ->where($expressionBuilder->equal('`session_id`', ':sessionId'))
                ->getQuery(),
            $sessionIdParameters
        );
        if ($existingSessionId === false) {
            return false;
        }

        self::recordActivity($db, $sessionId, (string) ($_SERVER['REMOTE_ADDR'] ?? ''), $currentPage);

        $sessionExpire = 120;
        $sessionExpireOption = $db->fetchOne(
            $db->createQueryBuilder()
                ->select('`value`')
                ->from('`options`')
                ->where($expressionBuilder->equal('`key`', ':optionKey'))
                ->getQuery(),
            QueryParameters::create([QueryParameter::string('optionKey', 'session_expire')])
        );
        if (! empty($sessionExpireOption)) {
            $sessionExpire = (int) $sessionExpireOption;
        }

        $expirationDate = (new DateTime())
            ->add(new DateInterval('PT' . $sessionExpire . 'M'))
            ->getTimestamp();
        $db->update(
            $db->createQueryBuilder()
                ->update('`security_token`')
                ->set('`expiration_date`', ':expirationDate')
                ->where($expressionBuilder->equal('`token`', ':sessionId'))
                ->getQuery(),
            QueryParameters::create([
                QueryParameter::int('expirationDate', $expirationDate),
                QueryParameter::string('sessionId', $sessionId),
            ])
        );

        return true;
    }

    /**
     * Records the browser's last contact with the session: when, and from which address. Also records the page when
     * given: a React page sends it with its keep-alive, a legacy page records it in its header on every load.
     *
     * @param ConnectionInterface $db
     * @param string $sessionId
     * @param string $ipAddress
     * @param int|null $currentPage the topology page the browser is on
     *
     * @throws ConnectionException
     * @throws QueryBuilderException
     * @throws ExpressionBuilderException
     */
    public static function recordActivity(
        ConnectionInterface $db,
        string $sessionId,
        string $ipAddress,
        ?int $currentPage = null,
    ): void {
        $queryBuilder = $db->createQueryBuilder()
            ->update('`session`')
            ->set('`last_reload`', ':lastReload')
            ->set('`ip_address`', ':ipAddress')
            ->where($db->createExpressionBuilder()->equal('`session_id`', ':sessionId'));
        $parameters = [
            QueryParameter::int('lastReload', time()),
            QueryParameter::string('ipAddress', $ipAddress),
            QueryParameter::string('sessionId', $sessionId),
        ];
        if ($currentPage !== null) {
            $queryBuilder->set('`current_page`', ':currentPage');
            $parameters[] = QueryParameter::int('currentPage', $currentPage);
        }

        $db->update($queryBuilder->getQuery(), QueryParameters::create($parameters));
    }

    /**
     * @param string $sessionId
     * @param CentreonDB $pearDB
     *
     * @throws PDOException
     * @return int|string
     */
    public static function getUser($sessionId, $pearDB)
    {
        $sessionId = mb_trim(str_replace(['_', '%'], ['', ''], $sessionId));
        $userId = $pearDB->fetchOne(
            'SELECT user_id FROM session WHERE `session_id` = :session_id',
            QueryParameters::create([QueryParameter::string('session_id', $sessionId)])
        );
        if ($userId === false) {
            return 0;
        }

        return $userId;
    }

    public static function resolveSessionCookie(): string
    {
        // Build session cookie name/value robustly to support subdomains (e.g., PHPSESSID_{SITE})
        $sessionName = session_name();
        if ($sessionName === '' || $sessionName === false) {
            $iniSessionName = ini_get('session.name');
            $sessionName = is_string($iniSessionName) && $iniSessionName !== '' ? $iniSessionName : 'PHPSESSID';
        }

        $sessionId = session_id();
        if ($sessionId === '' || $sessionId === false) {
            // Fallback: try cookie matching the current session name
            if (isset($_COOKIE[$sessionName]) && is_string($_COOKIE[$sessionName])) {
                $sessionId = $_COOKIE[$sessionName];
            } else {
                // Last resort: find any cookie starting with session name (e.g., PHPSESSID_{SITE})
                foreach ($_COOKIE as $cookieKey => $cookieVal) {
                    if (is_string($cookieKey) && str_starts_with($cookieKey, $sessionName) && is_string($cookieVal)) {
                        $sessionName = $cookieKey;
                        $sessionId = $cookieVal;
                        break;
                    }
                }
            }
        }

        if (empty($sessionId)) {
            CentreonLog::create()->error(
                CentreonLog::TYPE_BUSINESS_LOG,
                'Unable to resolve session cookie: no valid session ID found'
            );

            throw new RuntimeException('Unable to resolve session cookie: no valid session ID found');
        }

        return $sessionName . '=' . $sessionId;
    }
}
