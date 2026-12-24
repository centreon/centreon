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

namespace App\Upgrade\Infrastructure\ApiPlatform\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Shared\Application\Command\CommandBus;
use App\Shared\Domain\Collection;
use App\Upgrade\Application\Command\UpdatePlatformCommand;
use App\Upgrade\Domain\Model\ModuleUpdateFailure;
use App\Upgrade\Infrastructure\ApiPlatform\Resource\UpdateResource;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers 204 when everything is updated: a Response returned by a processor is sent as it is.
 *
 * @implements ProcessorInterface<UpdateResource, UpdateResource|Response>
 */
final readonly class UpdateProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBus $commandBus,
    ) {
    }

    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): UpdateResource|Response
    {
        /** @var Collection<ModuleUpdateFailure> $failures */
        $failures = $this->commandBus->execute(new UpdatePlatformCommand());
        if ($failures->count() === 0) {
            return new Response(status: Response::HTTP_NO_CONTENT);
        }

        return new UpdateResource(array_map(
            static fn (ModuleUpdateFailure $failure): array => ['module' => $failure->module, 'reason' => $failure->reason],
            array_values($failures->toArray()),
        ));
    }
}
