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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\ServiceGroup;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\MonitoringConfiguration\Application\Command\CreateServiceGroupCommand;
use App\MonitoringConfiguration\Domain\Aggregate\GeoCoordinates;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroup;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupAlias;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupComment;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupName;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceTemplatePair;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplate\ServiceTemplateId;
use App\MonitoringConfiguration\Domain\Security\ResourceAccessRulePermissionEnum;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\ServiceGroup\CreateServiceGroupInput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\ServiceGroup\ServiceGroupResource;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\ServiceGroup\ServiceGroupServiceTemplateInput;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Application\Command\CommandBus;
use App\Shared\Domain\Collection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Webmozart\Assert\Assert;

/**
 * Answers with the detail of the created group, built from what was written: a Cloud creator who is a member of none
 * of its rules still gets it.
 *
 * @implements ProcessorInterface<CreateServiceGroupInput, ServiceGroupResource>
 */
final readonly class CreateServiceGroupProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBus $commandBus,
        private Security $security,
        private ServiceGroupResourceBuilder $resourceBuilder,
        #[Autowire(env: 'bool:default::IS_CLOUD_PLATFORM')]
        private bool $isCloudPlatform = false,
    ) {
    }

    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): ServiceGroupResource
    {
        $credentialUser = $this->security->getUser();
        Assert::isInstanceOf($credentialUser, CredentialUser::class);
        Assert::string($data->name);
        Assert::string($data->alias);
        $actor = $credentialUser->credential->actingUser();

        $command = new CreateServiceGroupCommand(
            name: ServiceGroupName::fromUserInput($data->name),
            alias: new ServiceGroupAlias(trim($data->alias)),
            actor: $actor,
            geoCoordinates: $data->geoCoords !== null && $data->geoCoords !== '' ? GeoCoordinates::fromString($data->geoCoords) : null,
            comment: $data->comment !== null && $data->comment !== '' ? new ServiceGroupComment($data->comment) : null,
            activated: $data->activated,
            serviceIds: new Collection(
                array_map(static fn (int $id): ServiceId => new ServiceId($id), array_values(array_unique($data->serviceIds))),
                ServiceId::class,
            ),
            serviceTemplates: new Collection(
                array_map($this->toServiceTemplatePair(...), $data->serviceTemplates),
                ServiceTemplatePair::class,
            ),
            // Validated on a Cloud platform only: elsewhere the rules are ignored, whatever their shape.
            resourceAccessRuleIds: new Collection(
                $this->isCloudPlatform
                    ? array_map(static fn (int $id): AccessGroupId => new AccessGroupId($id), array_values(array_unique($data->resourceAccessRuleIds)))
                    : [],
                AccessGroupId::class,
            ),
            mayGiveEveryResourceAccessRule: $this->isCloudPlatform
                && $this->security->isGranted(ResourceAccessRulePermissionEnum::CanReadAndWrite->value),
        );

        $serviceGroup = $this->commandBus->execute($command);
        Assert::isInstanceOf($serviceGroup, ServiceGroup::class);

        return $this->resourceBuilder->build($serviceGroup, $actor);
    }

    private function toServiceTemplatePair(ServiceGroupServiceTemplateInput $input): ServiceTemplatePair
    {
        Assert::integer($input->hostTemplateId);
        Assert::integer($input->serviceTemplateId);

        return new ServiceTemplatePair(new HostTemplateId($input->hostTemplateId), new ServiceTemplateId($input->serviceTemplateId));
    }
}
