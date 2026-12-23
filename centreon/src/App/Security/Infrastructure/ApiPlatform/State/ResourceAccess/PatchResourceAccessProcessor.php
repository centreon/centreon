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

namespace App\Security\Infrastructure\ApiPlatform\State\ResourceAccess;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Security\Application\Command\PatchResourceAccessCommand;
use App\Security\Domain\Aggregate\ResourceAccess;
use App\Security\Domain\Aggregate\ResourceAccessId;
use App\Security\Domain\Aggregate\ResourceAccessName;
use App\Security\Infrastructure\ApiPlatform\Resource\ResourceAccess\PatchResourceAccessInput;
use App\Security\Infrastructure\ApiPlatform\Resource\ResourceAccess\ResourceAccessResource;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Application\Command\CommandBus;
use Symfony\Bundle\SecurityBundle\Security;
use Webmozart\Assert\Assert;

/**
 * No property can be null, and the input refuses one sent as null: null here is a key left out.
 *
 * @implements ProcessorInterface<PatchResourceAccessInput, ResourceAccessResource>
 */
final readonly class PatchResourceAccessProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBus $commandBus,
        private Security $security,
        private ResourceAccessResourceBuilder $resourceBuilder,
    ) {
    }

    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): ResourceAccessResource
    {
        Assert::isInstanceOf($data, PatchResourceAccessInput::class);
        Assert::keyExists($uriVariables, 'id');
        Assert::integer($uriVariables['id']);
        $user = $this->security->getUser();
        Assert::isInstanceOf($user, CredentialUser::class);

        $resourceAccess = $this->commandBus->execute(new PatchResourceAccessCommand(
            id: new ResourceAccessId($uriVariables['id']),
            actor: $user->credential->actingUser(),
            name: $data->name !== null ? new ResourceAccessName(trim($data->name)) : null,
            description: $data->description !== null ? trim($data->description) : null,
            comment: $data->comment,
            isActivated: $data->activated,
            accessGroupIds: $data->accessGroupIds,
            targetIds: $data->targetIds(),
            includesAll: $data->includesAll(),
        ));
        Assert::isInstanceOf($resourceAccess, ResourceAccess::class);

        return $this->resourceBuilder->build($resourceAccess);
    }
}
