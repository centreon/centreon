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

namespace App\Security\Infrastructure\ApiPlatform\State\MenuAccess;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Security\Application\Command\CreateMenuAccessCommand;
use App\Security\Domain\Aggregate\MenuAccess;
use App\Security\Domain\Aggregate\MenuAccessName;
use App\Security\Infrastructure\ApiPlatform\Resource\MenuAccess\CreateMenuAccessInput;
use App\Security\Infrastructure\ApiPlatform\Resource\MenuAccess\MenuAccessInputMapper;
use App\Security\Infrastructure\ApiPlatform\Resource\MenuAccess\MenuAccessResource;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Application\Command\CommandBus;
use Symfony\Bundle\SecurityBundle\Security;
use Webmozart\Assert\Assert;

/**
 * @implements ProcessorInterface<CreateMenuAccessInput, MenuAccessResource>
 */
final readonly class CreateMenuAccessProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBus $commandBus,
        private Security $security,
        private MenuAccessResourceBuilder $resourceBuilder,
    ) {
    }

    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): MenuAccessResource
    {
        Assert::isInstanceOf($data, CreateMenuAccessInput::class);
        $user = $this->security->getUser();
        Assert::isInstanceOf($user, CredentialUser::class);

        $menuAccess = $this->commandBus->execute(new CreateMenuAccessCommand(
            name: new MenuAccessName(trim($data->name)),
            actor: $user->credential->actingUser(),
            alias: trim($data->alias),
            comment: $data->comment,
            isActivated: $data->activated,
            accessGroupIds: $data->accessGroupIds,
            pageRights: MenuAccessInputMapper::toPageRights($data->pages),
        ));
        Assert::isInstanceOf($menuAccess, MenuAccess::class);

        return $this->resourceBuilder->build($menuAccess);
    }
}
