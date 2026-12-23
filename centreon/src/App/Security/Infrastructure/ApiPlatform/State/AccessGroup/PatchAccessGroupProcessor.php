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

namespace App\Security\Infrastructure\ApiPlatform\State\AccessGroup;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Security\Application\Command\PatchAccessGroupCommand;
use App\Security\Domain\Aggregate\AccessGroup;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessGroupLinkTypeEnum;
use App\Security\Domain\Aggregate\AccessGroupName;
use App\Security\Infrastructure\ApiPlatform\Resource\AccessGroup\AccessGroupResource;
use App\Security\Infrastructure\ApiPlatform\Resource\AccessGroup\PatchAccessGroupInput;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Application\Command\CommandBus;
use Symfony\Bundle\SecurityBundle\Security;
use Webmozart\Assert\Assert;

/**
 * No property can be null, and the input refuses one sent as null: null here is a key left out.
 *
 * @implements ProcessorInterface<PatchAccessGroupInput, AccessGroupResource>
 */
final readonly class PatchAccessGroupProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBus $commandBus,
        private Security $security,
        private AccessGroupResourceBuilder $resourceBuilder,
    ) {
    }

    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): AccessGroupResource
    {
        Assert::isInstanceOf($data, PatchAccessGroupInput::class);
        Assert::keyExists($uriVariables, 'id');
        Assert::integer($uriVariables['id']);
        $user = $this->security->getUser();
        Assert::isInstanceOf($user, CredentialUser::class);

        $accessGroup = $this->commandBus->execute(new PatchAccessGroupCommand(
            id: new AccessGroupId($uriVariables['id']),
            actor: $user->credential->actingUser(),
            name: $data->name !== null ? new AccessGroupName(trim($data->name)) : null,
            alias: $data->alias !== null ? trim($data->alias) : null,
            isActivated: $data->activated,
            links: array_filter(
                [
                    AccessGroupLinkTypeEnum::Contact->value => $data->contactIds,
                    AccessGroupLinkTypeEnum::ContactGroup->value => $data->contactGroupIds,
                    AccessGroupLinkTypeEnum::MenuAccess->value => $data->menuAccessIds,
                    AccessGroupLinkTypeEnum::ActionAccess->value => $data->actionAccessIds,
                    AccessGroupLinkTypeEnum::ResourceAccess->value => $data->resourceAccessIds,
                ],
                static fn (?array $ids): bool => $ids !== null,
            ),
        ));
        Assert::isInstanceOf($accessGroup, AccessGroup::class);

        return $this->resourceBuilder->build($accessGroup);
    }
}
