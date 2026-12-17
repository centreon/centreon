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

namespace App\MonitoringConfiguration\Application\Service;

use App\MonitoringConfiguration\Domain\Exception\ResourceAccessRuleNotFoundException;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Repository\ResourceAccessRepository;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;

final readonly class ResourceAccessRuleGuard
{
    public function __construct(
        private ResourceAccessRepository $resourceAccessRepository,
        private AccessScopeResolver $accessScopes,
    ) {
    }

    /**
     * Every given id must be a rule the actor may give: any rule when $mayGiveEveryRule, otherwise one they are a
     * member of. An unknown rule and one the actor may not give are refused alike.
     *
     * @param Collection<AccessGroupId> $ruleIds
     *
     * @throws ResourceAccessRuleNotFoundException
     */
    public function assertGiveable(
        Collection $ruleIds,
        ActingUser $actor,
        bool $mayGiveEveryRule,
        string $criterion = 'resourceAccessRuleIds',
    ): void {
        if (count($ruleIds) === 0) {
            return;
        }

        $existingIdValues = array_values(array_map(
            static fn (AccessGroupId $id): int => $id->value,
            $this->resourceAccessRepository->findExistingRuleIds($ruleIds)->toArray(),
        ));
        $missingIds = $mayGiveEveryRule
            ? array_values(array_diff(array_map(static fn (AccessGroupId $id): int => $id->value, array_values($ruleIds->toArray())), $existingIdValues))
            : $this->accessScopes->resourceAccessRules($actor)->missing($ruleIds, $existingIdValues);

        if ($missingIds !== []) {
            throw new ResourceAccessRuleNotFoundException(array_values(array_unique($missingIds)), $criterion);
        }
    }
}
