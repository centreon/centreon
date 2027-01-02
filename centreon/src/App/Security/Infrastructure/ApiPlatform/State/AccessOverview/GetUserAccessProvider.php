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
use App\Security\Domain\Aggregate\AccessOverview\AccessSource;
use App\Security\Domain\Aggregate\AccessOverview\UserAccess;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Repository\AccessOverviewRepository;
use App\Security\Infrastructure\ApiPlatform\Resource\AccessOverview\AccessSourceOutput;
use App\Security\Infrastructure\ApiPlatform\Resource\AccessOverview\SectionRightsOutput;
use App\Security\Infrastructure\ApiPlatform\Resource\AccessOverview\UserAccessResource;
use Webmozart\Assert\Assert;

/**
 * @implements ProviderInterface<UserAccessResource>
 */
final readonly class GetUserAccessProvider implements ProviderInterface
{
    public function __construct(
        private AccessOverviewRepository $repository,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?UserAccessResource
    {
        Assert::numeric($uriVariables['id'] ?? null);
        $access = $this->repository->findUserAccess(new UserId((int) $uriVariables['id']));

        if (! $access instanceof UserAccess) {
            return null;
        }

        return new UserAccessResource(
            id: $access->id->value,
            name: $access->name,
            isAdministrator: $access->isAdministrator,
            hostsCount: $access->hostCount,
            actionsCount: \count($access->rights->actions),
            sections: array_values(array_map(SectionRightsOutput::fromSectionRights(...), $access->rights->bySection()->toArray())),
            accessRules: array_map(
                static fn (AccessSource $source): AccessSourceOutput => new AccessSourceOutput(
                    $source->ruleId,
                    $source->ruleName,
                    $source->type,
                    $source->through,
                ),
                $access->sources,
            ),
        );
    }
}
