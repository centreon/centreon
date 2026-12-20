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

use Adaptation\Log\Enum\LogChannelEnum;
use Adaptation\Log\Logger;
use Psr\Log\LoggerInterface;

require_once _CENTREON_PATH_ . 'www/class/centreonSession.class.php';
require_once __DIR__ . '/webService.class.php';

/**
 * Class
 *
 * @class CentreonKeepalive
 */
class CentreonKeepalive extends CentreonWebService
{
    /**
     * CentreonKeepalive constructor
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Keep alive
     * @throws PDOException
     * @throws RestUnauthorizedException
     */
    public function getKeepAlive(): void
    {
        $currentPage = self::readCurrentPage($this->arguments, Logger::create(LogChannelEnum::WEB));
        if (! $this->createSession()->updateSession($this->pearDB, $currentPage)) {
            // 401: the session no longer exists, expired or ended by a logout
            throw new RestUnauthorizedException(_('Session is expired'));
        }
    }

    /**
     * The topology page of the React page the browser is on, which the React app sends with its keep-alive. Null when
     * absent or invalid: the page last recorded is kept.
     *
     * @param array<array-key, mixed> $arguments
     */
    public static function readCurrentPage(array $arguments, LoggerInterface $logger): ?int
    {
        // a legacy page sends none: its header records the page
        if (! array_key_exists('page', $arguments)) {
            return null;
        }

        // a topology page is positive; the maximum is that of the INT `session`.`current_page` column
        $page = filter_var(
            $arguments['page'],
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 2_147_483_647]]
        );
        if ($page === false) {
            $logger->warning('Keep-alive: the page sent is no topology page, the page last recorded is kept', [
                // JSON encoded and cut short: the value stays on one short log line
                'page' => mb_substr((string) json_encode($arguments['page']), 0, 64),
            ]);

            return null;
        }

        return $page;
    }

    /**
     * Authorize to access to the action
     *
     * @param string $action The action name
     * @param array $user The current user
     * @param bool $isInternal If the api is call in internal
     * @return bool If the user has access to the action
     */
    public function authorize($action, $user, $isInternal = false)
    {
        return $isInternal;
    }

    /**
     * The session of the browser calling. A seam: tests return a session that skips session_start(), which fails once
     * PHPUnit has written output.
     */
    protected function createSession(): CentreonSession
    {
        return new CentreonSession();
    }
}
