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

namespace App\Security\Domain\Aggregate\AccessOverview;

use App\Shared\Domain\Collection;

/**
 * Who the access rules apply to, and what they give.
 */
final readonly class AccessOverview
{
    /**
     * @param list<PlatformUser> $users
     * @param list<AccessRuleOverview> $rules
     * @param list<MenuSection> $sections
     * @param int $hostCount the monitored hosts
     * @param ?\DateTimeImmutable $calculatedAt when the visible resources were last computed, null when they never were
     */
    public function __construct(
        public array $users,
        public array $rules,
        public array $sections,
        public int $hostCount,
        public ?\DateTimeImmutable $calculatedAt,
    ) {
    }

    /**
     * @return Collection<PlatformUser>
     */
    public function administrators(): Collection
    {
        return $this->usersWhere(static fn (PlatformUser $user): bool => $user->isAdministrator);
    }

    /**
     * @return Collection<PlatformUser>
     */
    public function restrictedUsers(): Collection
    {
        return $this->usersWhere(static fn (PlatformUser $user): bool => ! $user->isAdministrator && $user->ruleIds !== []);
    }

    /**
     * @return Collection<PlatformUser>
     */
    public function usersWithoutRule(): Collection
    {
        return $this->usersWhere(static fn (PlatformUser $user): bool => ! $user->isAdministrator && $user->ruleIds === []);
    }

    /**
     * An administrator has every right: a rule applies to the other users only.
     */
    public function countUsersOf(AccessRuleOverview $rule): int
    {
        return \count(array_filter(
            $this->restrictedUsers()->toArray(),
            static fn (PlatformUser $user): bool => \in_array($rule->id, $user->ruleIds, true),
        ));
    }

    /**
     * @return Collection<AccessRuleOverview>
     */
    public function rulesGiving(SensitiveRightEnum $right): Collection
    {
        return new Collection(array_values(array_filter(
            $this->rules,
            static fn (AccessRuleOverview $rule): bool => $rule->isActivated && $right->isGivenBy($rule->rights),
        )), AccessRuleOverview::class);
    }

    /**
     * @return int administrators left out
     */
    public function countUsersWith(SensitiveRightEnum $right): int
    {
        $ruleIds = array_column($this->rulesGiving($right)->toArray(), 'id');

        return \count(array_filter(
            $this->restrictedUsers()->toArray(),
            static fn (PlatformUser $user): bool => array_intersect($ruleIds, $user->ruleIds) !== [],
        ));
    }

    /**
     * @param callable(PlatformUser): bool $isKept
     *
     * @return Collection<PlatformUser>
     */
    private function usersWhere(callable $isKept): Collection
    {
        return new Collection(array_values(array_filter($this->users, $isKept)), PlatformUser::class);
    }
}
