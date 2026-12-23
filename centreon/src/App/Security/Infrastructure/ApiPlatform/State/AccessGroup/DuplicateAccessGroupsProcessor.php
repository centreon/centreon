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
use App\Security\Application\Command\DuplicateAccessGroupsCommand;
use App\Security\Application\Command\DuplicatedAccessGroups;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessGroupName;
use App\Security\Infrastructure\ApiPlatform\Resource\AccessGroup\DuplicateAccessGroupResource;
use App\Security\Infrastructure\ApiPlatform\Resource\AccessGroup\DuplicateAccessGroupsInput;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Application\Command\CommandBus;
use App\Shared\Domain\Collection;
use Symfony\Bundle\SecurityBundle\Security;
use Webmozart\Assert\Assert;

/**
 * Answers one member per copy made, then one per requested group that could not be copied.
 *
 * @implements ProcessorInterface<DuplicateAccessGroupsInput, list<DuplicateAccessGroupResource>>
 */
final readonly class DuplicateAccessGroupsProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBus $commandBus,
        private Security $security,
    ) {
    }

    /**
     * @param mixed $data
     *
     * @return list<DuplicateAccessGroupResource>
     */
    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): array
    {
        Assert::isInstanceOf($data, DuplicateAccessGroupsInput::class);
        $user = $this->security->getUser();
        Assert::isInstanceOf($user, CredentialUser::class);

        $result = $this->commandBus->execute(new DuplicateAccessGroupsCommand(
            ids: new Collection(
                array_map(static fn (int $id): AccessGroupId => new AccessGroupId($id), array_values($data->ids)),
                AccessGroupId::class,
            ),
            actor: $user->credential->actingUser(),
            copiesPerGroup: $data->nbDuplicates,
        ));
        Assert::isInstanceOf($result, DuplicatedAccessGroups::class);

        $outputs = [];
        foreach ($result->copies as $copy) {
            $outputs[] = new DuplicateAccessGroupResource($copy->id()->value, 204, 'Access group duplicated successfully');
        }

        foreach ($result->missingIds as $id) {
            $outputs[] = new DuplicateAccessGroupResource(null, 404, "Access group with ID {$id} not found", $id);
        }

        foreach ($result->nameTooLongIds as $id) {
            $outputs[] = new DuplicateAccessGroupResource(
                null,
                422,
                sprintf('The name of the copies would not fit in %d characters once stored', AccessGroupName::MAX_LENGTH),
                $id,
            );
        }

        return $outputs;
    }
}
