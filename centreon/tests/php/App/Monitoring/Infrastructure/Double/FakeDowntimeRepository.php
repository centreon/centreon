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

namespace Tests\App\Monitoring\Infrastructure\Double;

use App\Monitoring\Domain\Model\Downtime\Downtime;
use App\Monitoring\Domain\Model\Downtime\DowntimeId;
use App\Monitoring\Domain\Repository\Criteria\DowntimeCriteria;
use App\Monitoring\Domain\Repository\DowntimeRepository;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Collection;

final class FakeDowntimeRepository implements DowntimeRepository
{
    /** @var array<int, Downtime> the downtimes findOne() and findAll() know, indexed by id */
    private array $stored = [];

    /** @var array<int, true> the ids of stored downtimes hidden from an actor whose access is restricted */
    private array $outOfRestrictedScope = [];

    public function add(Downtime $downtime, bool $inRestrictedScope = true): void
    {
        $this->stored[$downtime->id()->value] = $downtime;
        if (! $inRestrictedScope) {
            $this->outOfRestrictedScope[$downtime->id()->value] = true;
        }
    }

    /**
     * Every stored downtime, whatever the criteria: it ignores the restricted scope too. The listing's filters and
     * scope are SQL, pinned by the repository's integration test.
     */
    public function findAll(DowntimeCriteria $criteria): \IteratorAggregate&\Countable
    {
        return new Collection(array_values($this->stored), Downtime::class);
    }

    public function findOne(DowntimeId $id, ActingUser $actor): ?Downtime
    {
        if (! $actor->hasUnrestrictedResourceAccess() && isset($this->outOfRestrictedScope[$id->value])) {
            return null;
        }

        return $this->stored[$id->value] ?? null;
    }
}
