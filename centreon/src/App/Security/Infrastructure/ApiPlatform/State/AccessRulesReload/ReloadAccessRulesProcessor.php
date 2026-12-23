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

namespace App\Security\Infrastructure\ApiPlatform\State\AccessRulesReload;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Security\Application\Command\ReloadAccessRulesCommand;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Infrastructure\ApiPlatform\Resource\AccessRulesReload\ReloadAccessRulesInput;
use App\Shared\Application\Command\CommandBus;
use App\Shared\Domain\Collection;
use Webmozart\Assert\Assert;

/**
 * @implements ProcessorInterface<ReloadAccessRulesInput, void>
 */
final readonly class ReloadAccessRulesProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBus $commandBus,
    ) {
    }

    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        Assert::isInstanceOf($data, ReloadAccessRulesInput::class);

        $this->commandBus->execute(new ReloadAccessRulesCommand(
            $data->userIds === null ? null : new Collection(
                array_map(static fn (int $id): UserId => new UserId($id), $data->userIds),
                UserId::class,
            ),
        ));
    }
}
