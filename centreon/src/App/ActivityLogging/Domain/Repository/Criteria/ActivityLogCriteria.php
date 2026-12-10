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

namespace App\ActivityLogging\Domain\Repository\Criteria;

use App\ActivityLogging\Domain\Aggregate\ActionEnum;
use App\ActivityLogging\Domain\Aggregate\ActorId;
use App\ActivityLogging\Domain\Aggregate\TargetId;
use App\ActivityLogging\Domain\Aggregate\TargetTypeEnum;
use App\Shared\Domain\Repository\PaginableCriteria;
use App\Shared\Domain\Repository\PaginableCriteriaTrait;
use App\Shared\Domain\Repository\SortableCriteria;
use App\Shared\Domain\Repository\SortableCriteriaTrait;
use Webmozart\Assert\Assert;

final class ActivityLogCriteria implements SortableCriteria, PaginableCriteria
{
    use SortableCriteriaTrait;
    use PaginableCriteriaTrait;

    private ?string $name = null;

    /** @var list<ActorId> */
    private array $actorIds = [];

    /** @var list<TargetTypeEnum> */
    private array $targetTypes = [];

    private ?TargetId $targetId = null;

    /** @var list<ActionEnum> */
    private array $actions = [];

    private ?\DateTimeImmutable $dateFrom = null;

    private ?\DateTimeImmutable $dateTo = null;

    private function __construct()
    {
    }

    /**
     * Activity logs are not scoped by access rights: anyone allowed to read them sees every log.
     */
    public static function unscoped(): self
    {
        return new self();
    }

    /**
     * Logs whose stored name contains this text.
     */
    public function withName(string $name): self
    {
        Assert::stringNotEmpty($name);

        $new = clone $this;
        $new->name = $name;

        return $new;
    }

    public function withActorIds(ActorId ...$actorIds): self
    {
        $new = clone $this;
        $new->actorIds = array_values($actorIds);

        return $new;
    }

    public function withTargetTypes(TargetTypeEnum ...$targetTypes): self
    {
        $new = clone $this;
        $new->targetTypes = array_values($targetTypes);

        return $new;
    }

    public function withTargetId(TargetId $targetId): self
    {
        $new = clone $this;
        $new->targetId = $targetId;

        return $new;
    }

    public function withActions(ActionEnum ...$actions): self
    {
        $new = clone $this;
        $new->actions = array_values($actions);

        return $new;
    }

    public function withDateFrom(\DateTimeImmutable $dateFrom): self
    {
        $new = clone $this;
        $new->dateFrom = $dateFrom;

        return $new;
    }

    public function withDateTo(\DateTimeImmutable $dateTo): self
    {
        $new = clone $this;
        $new->dateTo = $dateTo;

        return $new;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    /**
     * @return list<ActorId>
     */
    public function getActorIds(): array
    {
        return $this->actorIds;
    }

    /**
     * @return list<TargetTypeEnum>
     */
    public function getTargetTypes(): array
    {
        return $this->targetTypes;
    }

    public function getTargetId(): ?TargetId
    {
        return $this->targetId;
    }

    /**
     * @return list<ActionEnum>
     */
    public function getActions(): array
    {
        return $this->actions;
    }

    public function getDateFrom(): ?\DateTimeImmutable
    {
        return $this->dateFrom;
    }

    public function getDateTo(): ?\DateTimeImmutable
    {
        return $this->dateTo;
    }

    public function getFieldMapping(): array
    {
        return [
            'date' => 'action_log_date',
        ];
    }
}
