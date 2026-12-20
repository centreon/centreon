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

namespace App\Monitoring\Domain\Repository\Criteria;

use App\Security\Domain\Repository\ActorScopedCriteriaTrait;
use Webmozart\Assert\Assert;

/**
 * Which host groups to read the health of, and how many of their hosts to list.
 */
final class HostGroupHealthCriteria
{
    use ActorScopedCriteriaTrait;

    /**
     * At most this many host groups are read at once; the widget mirrors it.
     */
    public const MAX_HOST_GROUPS = 20;

    /**
     * At most this many hosts are listed per host group, the most severe first; the counts cover them all.
     */
    public const MAX_HOSTS_PER_GROUP = 500;

    /** @var list<int> */
    private array $hostGroupIds = [];

    private int $hostLimit = self::MAX_HOSTS_PER_GROUP;

    private bool $ignoreHandledProblems = false;

    /**
     * @param list<int> $hostGroupIds
     */
    public function withHostGroupIds(array $hostGroupIds): self
    {
        Assert::notEmpty($hostGroupIds);
        Assert::allPositiveInteger($hostGroupIds);
        Assert::uniqueValues($hostGroupIds);
        Assert::maxCount($hostGroupIds, self::MAX_HOST_GROUPS);

        $new = clone $this;
        $new->hostGroupIds = $hostGroupIds;

        return $new;
    }

    /**
     * @return list<int>
     */
    public function getHostGroupIds(): array
    {
        return $this->hostGroupIds;
    }

    public function withHostLimit(int $hostLimit): self
    {
        Assert::range($hostLimit, 1, self::MAX_HOSTS_PER_GROUP);

        $new = clone $this;
        $new->hostLimit = $hostLimit;

        return $new;
    }

    public function getHostLimit(): int
    {
        return $this->hostLimit;
    }

    /**
     * Leaves acknowledged and in-downtime problems out of host colours, hence out of the ranking and the per-colour
     * counts.
     */
    public function withIgnoreHandledProblems(bool $ignoreHandledProblems): self
    {
        $new = clone $this;
        $new->ignoreHandledProblems = $ignoreHandledProblems;

        return $new;
    }

    public function ignoresHandledProblems(): bool
    {
        return $this->ignoreHandledProblems;
    }
}
