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
use App\Security\Application\Command\PatchMenuAccessCommand;
use App\Security\Domain\Aggregate\MenuAccess;
use App\Security\Domain\Aggregate\MenuAccessId;
use App\Security\Domain\Aggregate\MenuAccessName;
use App\Security\Infrastructure\ApiPlatform\Resource\MenuAccess\MenuAccessInputMapper;
use App\Security\Infrastructure\ApiPlatform\Resource\MenuAccess\MenuAccessResource;
use App\Security\Infrastructure\ApiPlatform\Resource\MenuAccess\PatchMenuAccessInput;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Application\Command\CommandBus;
use Symfony\Bundle\SecurityBundle\Security;
use Webmozart\Assert\Assert;

/**
 * No property can be null, and the input refuses one sent as null: null here is a key left out.
 *
 * @implements ProcessorInterface<PatchMenuAccessInput, MenuAccessResource>
 */
final readonly class PatchMenuAccessProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBus $commandBus,
        private Security $security,
        private MenuAccessResourceBuilder $resourceBuilder,
    ) {
    }

    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): MenuAccessResource
    {
        Assert::isInstanceOf($data, PatchMenuAccessInput::class);
        Assert::keyExists($uriVariables, 'id');
        Assert::integer($uriVariables['id']);
        $user = $this->security->getUser();
        Assert::isInstanceOf($user, CredentialUser::class);

        $menuAccess = $this->commandBus->execute(new PatchMenuAccessCommand(
            id: new MenuAccessId($uriVariables['id']),
            actor: $user->credential->actingUser(),
            name: $data->name !== null ? new MenuAccessName(trim($data->name)) : null,
            alias: $data->alias !== null ? trim($data->alias) : null,
            comment: $data->comment,
            isActivated: $data->activated,
            accessGroupIds: $data->accessGroupIds,
            pageRights: $data->pages !== null ? MenuAccessInputMapper::toPageRights($data->pages) : null,
        ));
        Assert::isInstanceOf($menuAccess, MenuAccess::class);

        return $this->resourceBuilder->build($menuAccess);
    }
}
