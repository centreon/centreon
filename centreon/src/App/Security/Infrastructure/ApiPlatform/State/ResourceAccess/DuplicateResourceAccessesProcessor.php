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
use App\Security\Application\Command\DuplicatedResourceAccesses;
use App\Security\Application\Command\DuplicateResourceAccessesCommand;
use App\Security\Domain\Aggregate\ResourceAccessId;
use App\Security\Domain\Aggregate\ResourceAccessName;
use App\Security\Infrastructure\ApiPlatform\Resource\ResourceAccess\DuplicateResourceAccessesInput;
use App\Security\Infrastructure\ApiPlatform\Resource\ResourceAccess\DuplicateResourceAccessResource;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Application\Command\CommandBus;
use App\Shared\Domain\Collection;
use Symfony\Bundle\SecurityBundle\Security;
use Webmozart\Assert\Assert;

/**
 * Answers one member per copy made, then one per requested resource access that could not be copied.
 *
 * @implements ProcessorInterface<DuplicateResourceAccessesInput, list<DuplicateResourceAccessResource>>
 */
final readonly class DuplicateResourceAccessesProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBus $commandBus,
        private Security $security,
    ) {
    }

    /**
     * @param mixed $data
     *
     * @return list<DuplicateResourceAccessResource>
     */
    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): array
    {
        Assert::isInstanceOf($data, DuplicateResourceAccessesInput::class);
        $user = $this->security->getUser();
        Assert::isInstanceOf($user, CredentialUser::class);

        $result = $this->commandBus->execute(new DuplicateResourceAccessesCommand(
            ids: new Collection(
                array_map(static fn (int $id): ResourceAccessId => new ResourceAccessId($id), array_values($data->ids)),
                ResourceAccessId::class,
            ),
            actor: $user->credential->actingUser(),
            copiesPerResourceAccess: $data->nbDuplicates,
        ));
        Assert::isInstanceOf($result, DuplicatedResourceAccesses::class);

        $outputs = [];
        foreach ($result->copies as $copy) {
            $outputs[] = new DuplicateResourceAccessResource($copy->id()->value, 204, 'Resource access duplicated successfully');
        }

        foreach ($result->missingIds as $id) {
            $outputs[] = new DuplicateResourceAccessResource(null, 404, "Resource access with ID {$id} not found", $id);
        }

        foreach ($result->nameTooLongIds as $id) {
            $outputs[] = new DuplicateResourceAccessResource(
                null,
                422,
                sprintf('The name of the copies would not fit in %d characters once stored', ResourceAccessName::MAX_LENGTH),
                $id,
            );
        }

        return $outputs;
    }
}
