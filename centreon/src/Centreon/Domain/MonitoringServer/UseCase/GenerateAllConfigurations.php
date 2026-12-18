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

namespace Centreon\Domain\MonitoringServer\UseCase;

use Adaptation\Log\Enum\LogChannelEnum;
use Adaptation\Log\Logger;
use Centreon\Domain\Contact\Contact;
use Centreon\Domain\Contact\Interfaces\ContactInterface;
use Centreon\Domain\Exception\TimeoutException;
use Centreon\Domain\MonitoringServer\Exception\ConfigurationMonitoringServerException;
use Centreon\Domain\MonitoringServer\Interfaces\MonitoringServerConfigurationRepositoryInterface;
use Centreon\Domain\MonitoringServer\Interfaces\MonitoringServerRepositoryInterface;
use Core\Security\AccessGroup\Application\Repository\ReadAccessGroupRepositoryInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * This class is designed to represent a use case to generate the monitoring server configurations.
 *
 * @package Centreon\Domain\MonitoringServer\UseCase
 */
class GenerateAllConfigurations
{
    /**
     * @param MonitoringServerRepositoryInterface $monitoringServerRepository
     * @param MonitoringServerConfigurationRepositoryInterface $configurationRepository
     * @param ReadAccessGroupRepositoryInterface $readAccessGroupRepositoryInterface
     * @param ContactInterface $contact
     */
    public function __construct(
        private readonly MonitoringServerRepositoryInterface $monitoringServerRepository,
        private readonly MonitoringServerConfigurationRepositoryInterface $configurationRepository,
        private readonly ReadAccessGroupRepositoryInterface $readAccessGroupRepositoryInterface,
        private readonly ContactInterface $contact,
    ) {
    }

    /**
     * @throws ConfigurationMonitoringServerException
     * @throws TimeoutException
     */
    public function execute(): void
    {
        try {
            if ($this->contact->isAdmin()) {
                $monitoringServers = $this->monitoringServerRepository->findServersWithoutRequestParameters();
            } else {
                if (
                    ! $this->contact->hasTopologyRole(Contact::ROLE_CONFIGURATION_MONITORING_SERVER_READ)
                    && ! $this->contact->hasTopologyRole(Contact::ROLE_CONFIGURATION_MONITORING_SERVER_READ_WRITE)
                ) {
                    throw new AccessDeniedException(
                        'Insufficient rights (required: ROLE_CONFIGURATION_MONITORING_SERVER_READ or '
                            . 'ROLE_CONFIGURATION_MONITORING_SERVER_READ_WRITE)'
                    );
                }

                $accessGroups = $this->readAccessGroupRepositoryInterface->findByContact($this->contact);

                $monitoringServers = $this->monitoringServerRepository->findAllServersWithAccessGroups(
                    $accessGroups
                );
            }
        } catch (AccessDeniedException $ex) {
            throw new AccessDeniedException($ex->getMessage());
        } catch (\Throwable $ex) {
            throw ConfigurationMonitoringServerException::errorRetrievingMonitoringServers($ex);
        }

        $monitoringServerIds = [];
        foreach ($monitoringServers as $monitoringServer) {
            $monitoringServerId = $monitoringServer->getId();
            if ($monitoringServerId === null) {
                Logger::create(LogChannelEnum::WEB)->error('Monitoring server id from repository is null');

                continue;
            }
            if ($monitoringServer->isActivate() === false) {
                Logger::create(LogChannelEnum::WEB)->info(
                    'Monitoring server disabled, not exported',
                    ['monitoring_server_id' => $monitoringServerId]
                );

                continue;
            }
            $monitoringServerIds[] = $monitoringServerId;
        }
        if ($monitoringServerIds === []) {
            return;
        }

        Logger::create(LogChannelEnum::WEB)->info('Synchronize LDAP contact groups');
        try {
            $this->configurationRepository->synchronizeLdapContactGroups();
        } catch (\Throwable $ex) {
            throw ConfigurationMonitoringServerException::errorOnLdapSynchronization($ex);
        }

        Logger::create(LogChannelEnum::WEB)->info(
            'Generate and move configuration files',
            ['monitoring_server_ids' => $monitoringServerIds]
        );
        $errors = $this->configurationRepository->generateAndMoveConfigurations($monitoringServerIds);
        if ($errors === []) {
            return;
        }

        $errorMessages = [];
        $onlyTimeouts = true;
        foreach ($errors as $monitoringServerId => $error) {
            $errorMessages[$monitoringServerId] = $error->getMessage();
            $onlyTimeouts = $onlyTimeouts && $error instanceof TimeoutException;
        }
        ksort($errorMessages);

        // Only timeouts: the API suggests the legacy export menu. Any other error is reported as a generation
        // error, so that a timeout on one server does not hide the errors of the others.
        if ($onlyTimeouts) {
            throw ConfigurationMonitoringServerException::timeoutOnServers($errorMessages);
        }

        throw ConfigurationMonitoringServerException::errorOnGenerations($errorMessages);
    }
}
