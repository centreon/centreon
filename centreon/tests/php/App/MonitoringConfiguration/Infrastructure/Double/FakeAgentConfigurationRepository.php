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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Double;

use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfiguration;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationId;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationName;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationNotFoundException;
use App\MonitoringConfiguration\Domain\Model\AgentConfiguration\AgentPoller;
use App\MonitoringConfiguration\Domain\Repository\AgentConfigurationRepository;
use App\MonitoringConfiguration\Domain\Repository\Criteria\AgentConfigurationCriteria;
use App\MonitoringConfiguration\Domain\Service\AgentConfigurationScopeResolver;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\Collection;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessRepository;

final class FakeAgentConfigurationRepository implements AgentConfigurationRepository
{
    /** @var array<int, AgentConfiguration> */
    public array $agentConfigurations = [];

    /** @var array<int, AgentPoller> the existing pollers, by id */
    public array $pollers = [];

    /** @var list<int> the ids given to update() */
    public array $updatedIds = [];

    /** @var list<int> the ids given to unlinkPoller() */
    public array $unlinkedPollerIds = [];

    /** @var list<array{pollerIds: list<int>, id: ?int}> the calls to lock() */
    public array $locks = [];

    private readonly AgentConfigurationScopeResolver $scopes;

    public function __construct(
        public readonly FakeResourceAccessRepository $resourceAccess = new FakeResourceAccessRepository(),
    ) {
        $this->scopes = new AgentConfigurationScopeResolver(new AccessScopeResolver($resourceAccess));
    }

    public function seedPoller(int $id, bool $isCentral = false): void
    {
        $this->pollers[$id] = new AgentPoller(new PollerId($id), "poller-{$id}", $isCentral);
    }

    public function getByPollerId(PollerId $pollerId): AgentConfiguration
    {
        foreach ($this->agentConfigurations as $agentConfiguration) {
            if ($agentConfiguration->isLinkedTo($pollerId)) {
                return $agentConfiguration;
            }
        }

        throw new AgentConfigurationNotFoundException(['poller_id' => $pollerId->value]);
    }

    public function findAll(AgentConfigurationCriteria $criteria): \IteratorAggregate&\Countable
    {
        throw new \LogicException('Not modeled: covered against a database.');
    }

    public function findOne(AgentConfigurationId $id, ActingUser $actor): ?AgentConfiguration
    {
        $agentConfiguration = $this->agentConfigurations[$id->value] ?? null;
        if (! $agentConfiguration instanceof AgentConfiguration) {
            return null;
        }

        $scope = $this->scopes->pollers($actor);
        foreach ($agentConfiguration->pollerIds as $pollerId) {
            if (! $scope->allows($pollerId)) {
                return null;
            }
        }

        return $agentConfiguration;
    }

    public function findPollerIds(AgentConfigurationId $id): Collection
    {
        return ($this->agentConfigurations[$id->value] ?? null)->pollerIds ?? new Collection([], PollerId::class);
    }

    public function lock(Collection $pollerIds, ?AgentConfigurationId $id = null): void
    {
        $this->locks[] = [
            'pollerIds' => array_values(array_map(static fn (PollerId $pollerId): int => $pollerId->value, $pollerIds->toArray())),
            'id' => $id?->value,
        ];
    }

    public function isNameUsed(AgentConfigurationName $name, ?AgentConfigurationId $excludingId = null): bool
    {
        foreach ($this->agentConfigurations as $id => $agentConfiguration) {
            if ($id !== $excludingId?->value && $agentConfiguration->name->value === $name->value) {
                return true;
            }
        }

        return false;
    }

    public function findPollers(Collection $ids): Collection
    {
        $pollers = [];
        foreach ($ids as $id) {
            if (isset($this->pollers[$id->value])) {
                $pollers[] = $this->pollers[$id->value];
            }
        }

        return new Collection($pollers, AgentPoller::class);
    }

    public function findLinkedPollerIds(Collection $among, ?AgentConfigurationId $excludingId = null): Collection
    {
        $linkedIds = [];
        foreach ($among as $pollerId) {
            foreach ($this->agentConfigurations as $id => $agentConfiguration) {
                if ($id !== $excludingId?->value && $agentConfiguration->isLinkedTo($pollerId)) {
                    $linkedIds[] = $pollerId;
                }
            }
        }

        return new Collection($linkedIds, PollerId::class);
    }

    public function add(AgentConfiguration $agentConfiguration): void
    {
        $id = max([0, ...array_keys($this->agentConfigurations)]) + 1;
        (new \ReflectionProperty(AggregateRoot::class, 'id'))->setValue($agentConfiguration, new AgentConfigurationId($id));

        $this->agentConfigurations[$id] = $agentConfiguration;
    }

    public function update(AgentConfiguration $agentConfiguration): void
    {
        $this->updatedIds[] = $agentConfiguration->id()->value;
        $this->agentConfigurations[$agentConfiguration->id()->value] = $agentConfiguration;
    }

    public function unlinkPoller(AgentConfiguration $agentConfiguration, PollerId $pollerId): void
    {
        $this->unlinkedPollerIds[] = $pollerId->value;
    }

    public function delete(AgentConfiguration $agentConfiguration): void
    {
        unset($this->agentConfigurations[$agentConfiguration->id()->value]);
    }
}
