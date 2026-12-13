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

namespace App\Monitoring\Infrastructure\ApiPlatform\State\Comment;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Monitoring\Application\Command\AddCommentsCommand;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Comment\AddCommentsInput;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Comment\CommentTargetInput;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Application\Command\CommandBus;
use Symfony\Bundle\SecurityBundle\Security;
use Webmozart\Assert\Assert;

/**
 * @implements ProcessorInterface<AddCommentsInput, void>
 */
final readonly class AddCommentsProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBus $commandBus,
        private Security $security,
    ) {
    }

    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        Assert::isInstanceOf($data, AddCommentsInput::class);
        Assert::notEmpty($data->resources);

        $credentialUser = $this->security->getUser();
        Assert::isInstanceOf($credentialUser, CredentialUser::class);
        $credential = $credentialUser->credential;

        $this->commandBus->execute(new AddCommentsCommand(
            resources: array_map(
                static fn (CommentTargetInput $target): MonitoredResourceId => new MonitoredResourceId($target->hostId, $target->serviceId),
                $data->resources,
            ),
            text: $data->text,
            persistent: $data->persistent,
            author: $credential->identifier->value,
            actor: $credential->actingUser(),
        ));
    }
}
