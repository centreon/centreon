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

namespace App\Monitoring\Infrastructure\ApiPlatform\State\Downtime;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Monitoring\Application\Command\ScheduleDowntimesCommand;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Downtime\DowntimeTargetInput;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Downtime\ScheduleDowntimesInput;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Application\Command\CommandBus;
use Symfony\Bundle\SecurityBundle\Security;
use Webmozart\Assert\Assert;

/**
 * @implements ProcessorInterface<ScheduleDowntimesInput, void>
 */
final readonly class ScheduleDowntimesProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBus $commandBus,
        private Security $security,
    ) {
    }

    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        Assert::isInstanceOf($data, ScheduleDowntimesInput::class);
        Assert::notNull($data->startTime);
        Assert::notNull($data->endTime);

        $credentialUser = $this->security->getUser();
        Assert::isInstanceOf($credentialUser, CredentialUser::class);
        $credential = $credentialUser->credential;

        $this->commandBus->execute(new ScheduleDowntimesCommand(
            resources: array_map(
                static fn (DowntimeTargetInput $target): MonitoredResourceId => new MonitoredResourceId($target->hostId, $target->serviceId),
                $data->resources,
            ),
            hostGroupIds: $data->hostGroupIds,
            serviceGroupIds: $data->serviceGroupIds,
            pollerIds: $data->pollerIds,
            startTime: $data->startTime,
            endTime: $data->endTime,
            fixed: $data->fixed,
            duration: $data->fixed ? null : $data->duration,
            withServices: $data->withServices,
            // the value the input checked the length of, as the domain trims it
            comment: trim($data->comment),
            author: $credential->identifier->value,
            actor: $credential->actingUser(),
        ));
    }
}
