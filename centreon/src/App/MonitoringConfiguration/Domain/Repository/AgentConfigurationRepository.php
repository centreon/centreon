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

namespace App\MonitoringConfiguration\Domain\Repository;

use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfiguration;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationId;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationName;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationNotFoundException;
use App\MonitoringConfiguration\Domain\Model\AgentConfiguration\AgentConfigurationSummary;
use App\MonitoringConfiguration\Domain\Model\AgentConfiguration\AgentPoller;
use App\MonitoringConfiguration\Domain\Repository\Criteria\AgentConfigurationCriteria;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Collection;

interface AgentConfigurationRepository
{
    /**
     * @throws AgentConfigurationNotFoundException
     */
    public function getByPollerId(PollerId $pollerId): AgentConfiguration;

    /**
     * The configurations linked to a poller, in the criteria's sort order, then by id. A restricted actor only gets
     * those whose pollers are all within their access scope.
     *
     * @return \IteratorAggregate<int, AgentConfigurationSummary>&\Countable
     */
    public function findAll(AgentConfigurationCriteria $criteria): \IteratorAggregate&\Countable;

    /**
     * Null when the id is unknown, or when the actor's scope does not allow every poller of the configuration.
     */
    public function findOne(AgentConfigurationId $id, ActingUser $actor): ?AgentConfiguration;

    /**
     * @return Collection<PollerId> the pollers linked to the configuration, none when the id is unknown
     */
    public function findPollerIds(AgentConfigurationId $id): Collection;

    /**
     * Takes the exclusive lock of the pollers, by id, then of the configuration, until the end of the transaction. To be
     * called before anything is read in it, so that what is read next is up to date.
     *
     * @param Collection<PollerId> $pollerIds
     */
    public function lock(Collection $pollerIds, ?AgentConfigurationId $id = null): void;

    /**
     * Whether another configuration has this name, compared with the column's collation.
     */
    public function isNameUsed(AgentConfigurationName $name, ?AgentConfigurationId $excludingId = null): bool;

    /**
     * Those of the given pollers that exist, by name. Not scoped by ACL.
     *
     * @param Collection<PollerId> $ids
     *
     * @return Collection<AgentPoller>
     */
    public function findPollers(Collection $ids): Collection;

    /**
     * Those of the given pollers that are linked to another configuration.
     *
     * @param Collection<PollerId> $among
     *
     * @return Collection<PollerId>
     */
    public function findLinkedPollerIds(Collection $among, ?AgentConfigurationId $excludingId = null): Collection;

    /**
     * Persists a new configuration with its poller links, and gives it its id.
     *
     * @throws AgentConfigurationAlreadyExistsException when its name was taken in between
     */
    public function add(AgentConfiguration $agentConfiguration): void;

    /**
     * Replaces the stored configuration, poller links included.
     *
     * @throws AgentConfigurationAlreadyExistsException when its name was taken in between
     */
    public function update(AgentConfiguration $agentConfiguration): void;

    public function unlinkPoller(AgentConfiguration $agentConfiguration, PollerId $pollerId): void;

    public function delete(AgentConfiguration $agentConfiguration): void;
}
