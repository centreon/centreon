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

namespace App\Security\Infrastructure\ApiPlatform\State\ActionAccess;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Security\Application\Command\CreateActionAccessCommand;
use App\Security\Domain\Aggregate\ActionAccess;
use App\Security\Domain\Aggregate\ActionAccessName;
use App\Security\Infrastructure\ApiPlatform\Resource\ActionAccess\ActionAccessResource;
use App\Security\Infrastructure\ApiPlatform\Resource\ActionAccess\CreateActionAccessInput;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Application\Command\CommandBus;
use Symfony\Bundle\SecurityBundle\Security;
use Webmozart\Assert\Assert;

/**
 * @implements ProcessorInterface<CreateActionAccessInput, ActionAccessResource>
 */
final readonly class CreateActionAccessProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBus $commandBus,
        private Security $security,
        private ActionAccessResourceBuilder $resourceBuilder,
    ) {
    }

    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): ActionAccessResource
    {
        Assert::isInstanceOf($data, CreateActionAccessInput::class);
        $user = $this->security->getUser();
        Assert::isInstanceOf($user, CredentialUser::class);

        $actionAccess = $this->commandBus->execute(new CreateActionAccessCommand(
            name: new ActionAccessName(trim($data->name)),
            actor: $user->credential->actingUser(),
            description: trim($data->description),
            isActivated: $data->activated,
            accessGroupIds: $data->accessGroupIds,
            actions: $data->actions,
        ));
        Assert::isInstanceOf($actionAccess, ActionAccess::class);

        return $this->resourceBuilder->build($actionAccess);
    }
}
