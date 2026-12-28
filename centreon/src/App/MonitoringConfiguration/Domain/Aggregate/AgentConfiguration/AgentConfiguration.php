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

namespace App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration;

use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\Collection;
use Webmozart\Assert\Assert;

/**
 * @extends AggregateRoot<AgentConfigurationId>
 */
class AgentConfiguration extends AggregateRoot
{
    public const DEFAULT_HOST = '0.0.0.0';
    public const DEFAULT_PORT = 4317;

    /**
     * @param Collection<PollerId> $pollerIds
     */
    public function __construct(
        ?AgentConfigurationId $id,
        public AgentConfigurationName $name,
        public readonly AgentConfigurationTypeEnum $type,
        public ConnectionModeEnum $connectionMode,
        public AbstractConfigurationParameters $configuration,
        public Collection $pollerIds = new Collection([], PollerId::class),
    ) {
        parent::__construct($id);
    }

    /**
     * A new configuration, without id until it is stored. Its type is the one its parameters are for.
     *
     * @param Collection<PollerId> $pollerIds at least one
     */
    public static function create(
        AgentConfigurationName $name,
        ConnectionModeEnum $connectionMode,
        AbstractConfigurationParameters $configuration,
        Collection $pollerIds,
    ): self {
        return new self(null, $name, $configuration->type(), $connectionMode, $configuration, self::distinctPollerIds($pollerIds));
    }

    /**
     * @param AbstractConfigurationParameters $configuration of the same type: the type of a configuration never changes
     * @param Collection<PollerId> $pollerIds at least one
     */
    public function update(
        AgentConfigurationName $name,
        ConnectionModeEnum $connectionMode,
        AbstractConfigurationParameters $configuration,
        Collection $pollerIds,
    ): void {
        Assert::same($configuration->type(), $this->type, 'The type of an agent configuration cannot change.');

        $this->pollerIds = self::distinctPollerIds($pollerIds);
        $this->name = $name;
        $this->connectionMode = $connectionMode;
        $this->configuration = $configuration;
    }

    public function isLinkedTo(PollerId $pollerId): bool
    {
        foreach ($this->pollerIds as $linkedPollerId) {
            if ($linkedPollerId->value === $pollerId->value) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param PollerId $pollerId a linked poller, not the last one
     */
    public function unlinkPoller(PollerId $pollerId): void
    {
        Assert::true($this->isLinkedTo($pollerId), 'The poller is not linked to the agent configuration.');

        $this->pollerIds = self::distinctPollerIds(new Collection(
            array_values(array_filter(
                $this->pollerIds->toArray(),
                static fn (PollerId $linkedPollerId): bool => $linkedPollerId->value !== $pollerId->value,
            )),
            PollerId::class,
        ));
    }

    /**
     * @param Collection<PollerId> $pollerIds
     *
     * @return Collection<PollerId>
     */
    private static function distinctPollerIds(Collection $pollerIds): Collection
    {
        Assert::minCount($pollerIds, 1, 'An agent configuration needs at least one poller.');

        $distinct = [];
        foreach ($pollerIds as $pollerId) {
            $distinct[$pollerId->value] ??= $pollerId;
        }

        return new Collection(array_values($distinct), PollerId::class);
    }
}
