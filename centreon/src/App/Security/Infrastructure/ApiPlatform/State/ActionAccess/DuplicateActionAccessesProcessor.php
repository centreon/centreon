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
use App\Security\Application\Command\DuplicateActionAccessesCommand;
use App\Security\Application\Command\DuplicatedActionAccesses;
use App\Security\Domain\Aggregate\ActionAccessId;
use App\Security\Domain\Aggregate\ActionAccessName;
use App\Security\Infrastructure\ApiPlatform\Resource\ActionAccess\DuplicateActionAccessesInput;
use App\Security\Infrastructure\ApiPlatform\Resource\ActionAccess\DuplicateActionAccessResource;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Application\Command\CommandBus;
use App\Shared\Domain\Collection;
use Symfony\Bundle\SecurityBundle\Security;
use Webmozart\Assert\Assert;

/**
 * Answers one member per copy made, then one per requested action access that could not be copied.
 *
 * @implements ProcessorInterface<DuplicateActionAccessesInput, list<DuplicateActionAccessResource>>
 */
final readonly class DuplicateActionAccessesProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBus $commandBus,
        private Security $security,
    ) {
    }

    /**
     * @param mixed $data
     *
     * @return list<DuplicateActionAccessResource>
     */
    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): array
    {
        Assert::isInstanceOf($data, DuplicateActionAccessesInput::class);
        $user = $this->security->getUser();
        Assert::isInstanceOf($user, CredentialUser::class);

        $result = $this->commandBus->execute(new DuplicateActionAccessesCommand(
            ids: new Collection(
                array_map(static fn (int $id): ActionAccessId => new ActionAccessId($id), array_values($data->ids)),
                ActionAccessId::class,
            ),
            actor: $user->credential->actingUser(),
            copiesPerActionAccess: $data->nbDuplicates,
        ));
        Assert::isInstanceOf($result, DuplicatedActionAccesses::class);

        $outputs = [];
        foreach ($result->copies as $copy) {
            $outputs[] = new DuplicateActionAccessResource($copy->id()->value, 204, 'Action access duplicated successfully');
        }

        foreach ($result->missingIds as $id) {
            $outputs[] = new DuplicateActionAccessResource(null, 404, "Action access with ID {$id} not found", $id);
        }

        foreach ($result->nameTooLongIds as $id) {
            $outputs[] = new DuplicateActionAccessResource(
                null,
                422,
                sprintf('The name of the copies would not fit in %d characters once stored', ActionAccessName::MAX_LENGTH),
                $id,
            );
        }

        return $outputs;
    }
}
