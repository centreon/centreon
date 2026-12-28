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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\AgentConfiguration;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\MonitoringConfiguration\Application\Command\UpdateAgentConfigurationCommand;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AbstractConfigurationParameters;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfiguration;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationId;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationName;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Repository\AgentConfigurationRepository;
use App\MonitoringConfiguration\Domain\Security\AgentConfigurationPermissionEnum;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\AgentConfigurationResource;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\CreateAgentConfigurationInput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\UpdateAgentConfigurationInput;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Application\Command\CommandBus;
use App\Shared\Domain\Collection;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Webmozart\Assert\Assert;

/**
 * @implements ProcessorInterface<UpdateAgentConfigurationInput, AgentConfigurationResource>
 */
final readonly class UpdateAgentConfigurationProcessor implements ProcessorInterface
{
    /**
     * @param TransformerInterface<CreateAgentConfigurationInput|UpdateAgentConfigurationInput, AbstractConfigurationParameters> $parametersTransformer
     */
    public function __construct(
        private CommandBus $commandBus,
        private Security $security,
        #[Autowire(service: AbstractConfigurationParametersTransformer::class)]
        private TransformerInterface $parametersTransformer,
        private AgentConfigurationResourceBuilder $resourceBuilder,
        private AgentConfigurationRepository $repository,
    ) {
    }

    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): AgentConfigurationResource
    {
        Assert::integer($uriVariables['id']);
        $id = new AgentConfigurationId($uriVariables['id']);
        Assert::string($data->name);
        $credentialUser = $this->security->getUser();
        Assert::isInstanceOf($credentialUser, CredentialUser::class);
        $actor = $credentialUser->credential->actingUser();

        $agentConfiguration = $this->commandBus->execute(new UpdateAgentConfigurationCommand(
            id: $id,
            name: new AgentConfigurationName($data->name),
            connectionMode: $data->connectionMode,
            configuration: $this->parametersTransformer->transform($data),
            pollerIds: new Collection(
                array_map(static fn (int $id): PollerId => new PollerId($id), array_values(array_unique($data->pollerIds))),
                PollerId::class,
            ),
            actor: $actor,
            linkedPollerIds: $this->repository->findPollerIds($id),
            mayManageCentral: $this->security->isGranted(AgentConfigurationPermissionEnum::CanManageCentral->value),
            mayUseEveryToken: $this->security->isGranted(AgentConfigurationPermissionEnum::CanUseEveryToken->value),
        ));
        Assert::isInstanceOf($agentConfiguration, AgentConfiguration::class);

        return $this->resourceBuilder->build($agentConfiguration, $actor);
    }
}
