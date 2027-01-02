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

namespace App\Security\Infrastructure\ApiPlatform\State\AccessOverview;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Security\Domain\Aggregate\AccessOverview\AccessRuleOverview;
use App\Security\Domain\Aggregate\AccessOverview\MenuSection;
use App\Security\Domain\Aggregate\AccessOverview\PlatformUser;
use App\Security\Domain\Aggregate\AccessOverview\SensitiveRightEnum;
use App\Security\Domain\Repository\AccessOverviewRepository;
use App\Security\Infrastructure\ApiPlatform\Resource\AccessOverview\AccessOverviewResource;
use App\Security\Infrastructure\ApiPlatform\Resource\AccessOverview\AccessRuleOverviewOutput;
use App\Security\Infrastructure\ApiPlatform\Resource\AccessOverview\MenuSectionOutput;
use App\Security\Infrastructure\ApiPlatform\Resource\AccessOverview\PlatformUserOutput;
use App\Security\Infrastructure\ApiPlatform\Resource\AccessOverview\SectionRightsOutput;
use App\Security\Infrastructure\ApiPlatform\Resource\AccessOverview\SensitiveRightOutput;

/**
 * @implements ProviderInterface<AccessOverviewResource>
 */
final readonly class GetAccessOverviewProvider implements ProviderInterface
{
    private const MAX_USERS_WITHOUT_RULE = 10;

    public function __construct(
        private AccessOverviewRepository $repository,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): AccessOverviewResource
    {
        $overview = $this->repository->find();
        $usersWithoutRule = array_values($overview->usersWithoutRule()->toArray());

        return new AccessOverviewResource(
            administratorsCount: \count($overview->administrators()),
            restrictedUsersCount: \count($overview->restrictedUsers()),
            usersWithoutRuleCount: \count($usersWithoutRule),
            usersWithoutRule: array_map(
                static fn (PlatformUser $user): PlatformUserOutput => new PlatformUserOutput($user->id->value, $user->name),
                \array_slice($usersWithoutRule, 0, self::MAX_USERS_WITHOUT_RULE),
            ),
            hostsCount: $overview->hostCount,
            calculatedAt: $overview->calculatedAt,
            menuSections: array_map(
                static fn (MenuSection $section): MenuSectionOutput => new MenuSectionOutput(
                    $section->number,
                    $section->name,
                    $section->pageCount,
                ),
                $overview->sections,
            ),
            sensitiveRights: array_map(
                static fn (SensitiveRightEnum $right): SensitiveRightOutput => new SensitiveRightOutput(
                    $right,
                    $overview->countUsersWith($right),
                    \count($overview->rulesGiving($right)),
                ),
                SensitiveRightEnum::cases(),
            ),
            accessRules: array_map(
                static fn (AccessRuleOverview $rule): AccessRuleOverviewOutput => new AccessRuleOverviewOutput(
                    id: $rule->id,
                    name: $rule->name,
                    alias: $rule->alias,
                    activated: $rule->isActivated,
                    usersCount: $overview->countUsersOf($rule),
                    hostsCount: $rule->hostCount,
                    actionsCount: \count($rule->rights->actions),
                    sections: array_values(array_map(SectionRightsOutput::fromSectionRights(...), $rule->rights->bySection()->toArray())),
                ),
                $overview->rules,
            ),
        );
    }
}
