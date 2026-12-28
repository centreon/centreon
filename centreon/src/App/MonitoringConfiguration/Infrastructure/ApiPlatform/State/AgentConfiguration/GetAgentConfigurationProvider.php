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
use ApiPlatform\State\ProviderInterface;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfiguration;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationId;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationNotFoundException;
use App\MonitoringConfiguration\Domain\Repository\AgentConfigurationRepository;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\AgentConfigurationResource;
use App\Security\Infrastructure\Security\CredentialUser;
use Symfony\Bundle\SecurityBundle\Security;
use Webmozart\Assert\Assert;

/**
 * @implements ProviderInterface<AgentConfigurationResource>
 */
final readonly class GetAgentConfigurationProvider implements ProviderInterface
{
    public function __construct(
        private Security $security,
        private AgentConfigurationRepository $repository,
        private AgentConfigurationResourceBuilder $resourceBuilder,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): AgentConfigurationResource
    {
        Assert::integer($uriVariables['id']);
        $id = new AgentConfigurationId($uriVariables['id']);

        $credentialUser = $this->security->getUser();
        Assert::isInstanceOf($credentialUser, CredentialUser::class);
        $actor = $credentialUser->credential->actingUser();

        $agentConfiguration = $this->repository->findOne($id, $actor);
        if (! $agentConfiguration instanceof AgentConfiguration) {
            throw new AgentConfigurationNotFoundException(['id' => $id->value]);
        }

        return $this->resourceBuilder->build($agentConfiguration, $actor);
    }
}
