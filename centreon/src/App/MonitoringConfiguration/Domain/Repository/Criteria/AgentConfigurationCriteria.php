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

namespace App\MonitoringConfiguration\Domain\Repository\Criteria;

use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationTypeEnum;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\PaginableCriteria;
use App\Shared\Domain\Repository\PaginableCriteriaTrait;
use App\Shared\Domain\Repository\SortableCriteria;
use App\Shared\Domain\Repository\SortableCriteriaTrait;
use Webmozart\Assert\Assert;

final class AgentConfigurationCriteria implements PaginableCriteria, SortableCriteria
{
    use PaginableCriteriaTrait;
    use SortableCriteriaTrait;
    use ActorScopedCriteriaTrait;

    private ?string $name = null;

    /** @var list<AgentConfigurationTypeEnum> */
    private array $types = [];

    /** @var ?Collection<PollerId> */
    private ?Collection $pollerIds = null;

    /**
     * Matches the configurations whose name contains the given value.
     */
    public function withName(string $name): self
    {
        // notEmpty() relies on empty(), which would wrongly reject a legitimate name of "0"
        Assert::stringNotEmpty($name);

        $new = clone $this;
        $new->name = $name;

        return $new;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    /**
     * Matches the configurations of one of these types.
     *
     * @param list<AgentConfigurationTypeEnum> $types
     */
    public function withTypes(array $types): self
    {
        Assert::notEmpty($types);

        $new = clone $this;
        $new->types = $types;

        return $new;
    }

    /**
     * @return list<AgentConfigurationTypeEnum> empty for every type
     */
    public function getTypes(): array
    {
        return $this->types;
    }

    /**
     * Matches the configurations linked to one of these pollers.
     *
     * @param Collection<PollerId> $pollerIds
     */
    public function withPollerIds(Collection $pollerIds): self
    {
        Assert::minCount($pollerIds, 1);

        $new = clone $this;
        $new->pollerIds = $pollerIds;

        return $new;
    }

    /**
     * @return ?Collection<PollerId>
     */
    public function getPollerIds(): ?Collection
    {
        return $this->pollerIds;
    }

    /**
     * Sortable fields exposed by the API, mapped to their `agent_configuration` table column.
     *
     * @return array<string, string>
     */
    public function getFieldMapping(): array
    {
        return [
            'name' => 'name',
            'type' => 'type',
        ];
    }
}
