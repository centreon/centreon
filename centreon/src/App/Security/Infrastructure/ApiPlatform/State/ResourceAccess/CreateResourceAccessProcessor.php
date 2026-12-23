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
use App\Security\Application\Command\CreateResourceAccessCommand;
use App\Security\Domain\Aggregate\ResourceAccess;
use App\Security\Domain\Aggregate\ResourceAccessName;
use App\Security\Domain\Aggregate\ResourceAccessTargets;
use App\Security\Infrastructure\ApiPlatform\Resource\ResourceAccess\CreateResourceAccessInput;
use App\Security\Infrastructure\ApiPlatform\Resource\ResourceAccess\ResourceAccessResource;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Application\Command\CommandBus;
use Symfony\Bundle\SecurityBundle\Security;
use Webmozart\Assert\Assert;

/**
 * @implements ProcessorInterface<CreateResourceAccessInput, ResourceAccessResource>
 */
final readonly class CreateResourceAccessProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBus $commandBus,
        private Security $security,
        private ResourceAccessResourceBuilder $resourceBuilder,
    ) {
    }

    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): ResourceAccessResource
    {
        Assert::isInstanceOf($data, CreateResourceAccessInput::class);
        $user = $this->security->getUser();
        Assert::isInstanceOf($user, CredentialUser::class);

        $resourceAccess = $this->commandBus->execute(new CreateResourceAccessCommand(
            name: new ResourceAccessName(trim($data->name)),
            actor: $user->credential->actingUser(),
            description: trim($data->description),
            comment: $data->comment,
            isActivated: $data->activated,
            accessGroupIds: $data->accessGroupIds,
            targets: new ResourceAccessTargets($data->targetIds(), $data->includesAll()),
        ));
        Assert::isInstanceOf($resourceAccess, ResourceAccess::class);

        return $this->resourceBuilder->build($resourceAccess);
    }
}
