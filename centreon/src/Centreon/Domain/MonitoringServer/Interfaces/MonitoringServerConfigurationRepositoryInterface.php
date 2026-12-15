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

namespace Centreon\Domain\MonitoringServer\Interfaces;

use Centreon\Domain\Authentication\Exception\AuthenticationException;
use Centreon\Domain\Exception\TimeoutException;
use Centreon\Domain\Repository\RepositoryException;

/**
 * @package Centreon\Domain\MonitoringServer\Interfaces
 */
interface MonitoringServerConfigurationRepositoryInterface
{
    /**
     * Refreshes the members of the LDAP contact groups from the LDAP servers. To be called once before generating
     * the configuration of one or several monitoring servers, which then do not refresh them themselves.
     *
     * @throws RepositoryException
     * @throws TimeoutException
     * @throws AuthenticationException
     */
    public function synchronizeLdapContactGroups(): void;

    /**
     * @param int $monitoringServerId
     * @throws RepositoryException
     * @throws TimeoutException
     * @throws AuthenticationException
     */
    public function generateConfiguration(int $monitoringServerId): void;

    /**
     * @param int $monitoringServerId
     * @throws RepositoryException
     * @throws TimeoutException
     * @throws AuthenticationException
     */
    public function moveExportFiles(int $monitoringServerId): void;

    /**
     * Generates then moves the configuration files of each monitoring server, several servers at a time.
     * A failing server does not stop the others.
     *
     * @param int[] $monitoringServerIds
     *
     * @return array<int, \Throwable> the error of each failed monitoring server, by monitoring server id
     */
    public function generateAndMoveConfigurations(array $monitoringServerIds): array;

    /**
     * @param int $monitoringServerId
     * @throws RepositoryException
     * @throws TimeoutException
     * @throws AuthenticationException
     */
    public function reloadConfiguration(int $monitoringServerId): void;
}
