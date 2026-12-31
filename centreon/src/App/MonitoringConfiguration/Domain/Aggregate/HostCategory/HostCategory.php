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

namespace App\MonitoringConfiguration\Domain\Aggregate\HostCategory;

use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\Collection;
use App\Shared\Domain\NoValue;

/**
 * A `hostcategories` row without a level: a row carrying one is a host severity.
 *
 * @extends AggregateRoot<HostCategoryId>
 */
final class HostCategory extends AggregateRoot
{
    /**
     * @param Collection<HostId> $hostIds
     * @param Collection<HostTemplateId> $hostTemplateIds
     */
    public function __construct(
        ?HostCategoryId $id,
        public readonly HostCategoryName $name,
        public readonly ?HostCategoryAlias $alias = null,
        public readonly ?HostCategoryComment $comment = null,
        public readonly bool $isActivated = true,
        public readonly Collection $hostIds = new Collection([], HostId::class),
        public readonly Collection $hostTemplateIds = new Collection([], HostTemplateId::class),
    ) {
        parent::__construct($id);
    }

    /**
     * A copy with the provided properties replaced: NoValue keeps the current one.
     *
     * @param NoValue|Collection<HostId> $hostIds
     * @param NoValue|Collection<HostTemplateId> $hostTemplateIds
     */
    public function with(
        NoValue|HostCategoryName $name = new NoValue(),
        NoValue|HostCategoryAlias $alias = new NoValue(),
        NoValue|HostCategoryComment|null $comment = new NoValue(),
        NoValue|bool $isActivated = new NoValue(),
        NoValue|Collection $hostIds = new NoValue(),
        NoValue|Collection $hostTemplateIds = new NoValue(),
    ): self {
        return new self(
            id: $this->id(),
            name: NoValue::resolve($name, $this->name),
            alias: NoValue::resolve($alias, $this->alias),
            comment: NoValue::resolve($comment, $this->comment),
            isActivated: NoValue::resolve($isActivated, $this->isActivated),
            hostIds: NoValue::resolve($hostIds, $this->hostIds),
            hostTemplateIds: NoValue::resolve($hostTemplateIds, $this->hostTemplateIds),
        );
    }

    /**
     * Whether everything but the activation is the same; the links are compared as sets.
     */
    public function hasSameDetailsAs(self $other): bool
    {
        return $this->name->value === $other->name->value
            && $this->alias?->value === $other->alias?->value
            && $this->comment?->value === $other->comment?->value
            && $this->sortedIdValues($this->hostIds) === $this->sortedIdValues($other->hostIds)
            && $this->sortedIdValues($this->hostTemplateIds) === $this->sortedIdValues($other->hostTemplateIds);
    }

    /**
     * @param Collection<HostId>|Collection<HostTemplateId> $ids
     *
     * @return list<int>
     */
    private function sortedIdValues(Collection $ids): array
    {
        $values = array_map(static fn (HostId|HostTemplateId $id): int => $id->value, array_values($ids->toArray()));
        sort($values);

        return $values;
    }
}
