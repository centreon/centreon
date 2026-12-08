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

use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroup;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplate\ServiceTemplateId;
use App\MonitoringConfiguration\Domain\Repository\HostRepository;
use App\MonitoringConfiguration\Domain\Repository\HostTemplateRepository;
use App\MonitoringConfiguration\Domain\Repository\ServiceRepository;
use App\MonitoringConfiguration\Domain\Repository\ServiceTemplateRepository;
use App\MonitoringConfiguration\Domain\Security\ResourceAccessRulePermissionEnum;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Host\HostTemplateOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Service\ServiceHostOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Service\ServiceTemplateOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\ServiceGroup\ServiceGroupResource;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\ServiceGroup\ServiceGroupResourceAccessRuleOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\ServiceGroup\ServiceGroupServiceOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\ServiceGroup\ServiceGroupServiceTemplateOutput;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Repository\ResourceAccessRepository;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Names the group's relations, each ordered by name, leaving out what the actor cannot see and what no longer has a
 * name.
 */
final readonly class ServiceGroupResourceBuilder
{
    /**
     * @param TransformerInterface<ServiceGroup, ServiceGroupResource> $transformer
     */
    public function __construct(
        #[Autowire(service: ServiceGroupResourceTransformer::class)]
        private TransformerInterface $transformer,
        private ServiceRepository $serviceRepository,
        private HostRepository $hostRepository,
        private HostTemplateRepository $hostTemplateRepository,
        private ServiceTemplateRepository $serviceTemplateRepository,
        private ResourceAccessRepository $resourceAccessRepository,
        private AccessScopeResolver $accessScopes,
        private AuthorizationCheckerInterface $authorizationChecker,
        #[Autowire(env: 'bool:default::IS_CLOUD_PLATFORM')]
        private bool $isCloudPlatform = false,
    ) {
    }

    public function build(ServiceGroup $serviceGroup, ActingUser $actor): ServiceGroupResource
    {
        $resource = $this->transformer->transform($serviceGroup);
        $resource->services = $this->services($serviceGroup, $actor);
        $resource->serviceTemplates = $this->serviceTemplates($serviceGroup);
        if ($this->isCloudPlatform) {
            $resource->resourceAccessRules = $this->resourceAccessRules($serviceGroup, $actor);
        }

        return $resource;
    }

    /**
     * @return list<ServiceGroupServiceOutput>
     */
    private function services(ServiceGroup $serviceGroup, ActingUser $actor): array
    {
        $pairs = $this->serviceRepository->findVisiblePairs($serviceGroup->services, $actor);
        if (count($pairs) === 0) {
            return [];
        }

        $hostIds = [];
        $serviceIds = [];
        foreach ($pairs as $pair) {
            $hostIds[$pair->hostId->value] = $pair->hostId;
            $serviceIds[$pair->serviceId->value] = $pair->serviceId;
        }
        $hostNames = $this->hostRepository->findNamesByIds(new Collection(array_values($hostIds), HostId::class))->toArray();
        $serviceNames = $this->serviceRepository->findNamesByIds(new Collection(array_values($serviceIds), ServiceId::class))->toArray();

        $outputs = [];
        foreach ($pairs as $pair) {
            $hostName = $hostNames[$pair->hostId->value] ?? null;
            $serviceName = $serviceNames[$pair->serviceId->value] ?? null;
            if ($hostName === null) {
                continue;
            }
            if ($serviceName === null) {
                continue;
            }

            $outputs[] = new ServiceGroupServiceOutput(
                id: $pair->serviceId->value,
                name: $hostName->value . ' / ' . $serviceName->value,
                host: new ServiceHostOutput($pair->hostId->value, $hostName->value),
            );
        }

        usort(
            $outputs,
            static fn (ServiceGroupServiceOutput $left, ServiceGroupServiceOutput $right): int => [mb_strtolower($left->host->name), mb_strtolower($left->name), $left->id]
                <=> [mb_strtolower($right->host->name), mb_strtolower($right->name), $right->id],
        );

        return $outputs;
    }

    /**
     * @return list<ServiceGroupServiceTemplateOutput>
     */
    private function serviceTemplates(ServiceGroup $serviceGroup): array
    {
        if (count($serviceGroup->serviceTemplates) === 0) {
            return [];
        }

        $hostTemplateIds = [];
        $serviceTemplateIds = [];
        foreach ($serviceGroup->serviceTemplates as $pair) {
            $hostTemplateIds[$pair->hostTemplateId->value] = $pair->hostTemplateId;
            $serviceTemplateIds[$pair->serviceTemplateId->value] = $pair->serviceTemplateId;
        }
        $hostTemplateNames = $this->hostTemplateRepository
            ->findNamesByIds(new Collection(array_values($hostTemplateIds), HostTemplateId::class))->toArray();
        $serviceTemplateNames = $this->serviceTemplateRepository
            ->findNamesByIds(new Collection(array_values($serviceTemplateIds), ServiceTemplateId::class))->toArray();

        $outputs = [];
        foreach ($serviceGroup->serviceTemplates as $pair) {
            $hostTemplateName = $hostTemplateNames[$pair->hostTemplateId->value] ?? null;
            $serviceTemplateName = $serviceTemplateNames[$pair->serviceTemplateId->value] ?? null;
            if ($hostTemplateName === null) {
                continue;
            }
            if ($serviceTemplateName === null) {
                continue;
            }

            $outputs[] = new ServiceGroupServiceTemplateOutput(
                hostTemplate: new HostTemplateOutput($pair->hostTemplateId->value, $hostTemplateName->value),
                serviceTemplate: new ServiceTemplateOutput($pair->serviceTemplateId->value, $serviceTemplateName->value),
            );
        }

        usort(
            $outputs,
            static fn (ServiceGroupServiceTemplateOutput $left, ServiceGroupServiceTemplateOutput $right): int => [
                mb_strtolower($left->hostTemplate->name), mb_strtolower($left->serviceTemplate->name), $left->hostTemplate->id, $left->serviceTemplate->id,
            ] <=> [
                mb_strtolower($right->hostTemplate->name), mb_strtolower($right->serviceTemplate->name), $right->hostTemplate->id, $right->serviceTemplate->id,
            ],
        );

        return $outputs;
    }

    /**
     * Every rule for a user allowed to manage them all, otherwise the ones they are a member of.
     *
     * @return list<ServiceGroupResourceAccessRuleOutput>
     */
    private function resourceAccessRules(ServiceGroup $serviceGroup, ActingUser $actor): array
    {
        $rules = $this->resourceAccessRepository->findRulesByServiceGroup($serviceGroup->id());
        if (count($rules) === 0) {
            return [];
        }

        $scope = $this->authorizationChecker->isGranted(ResourceAccessRulePermissionEnum::CanReadAndWrite->value)
            ? null
            : $this->accessScopes->resourceAccessRules($actor);

        $outputs = [];
        foreach ($rules as $rule) {
            if (! $scope instanceof AccessScope || $scope->allows($rule->id)) {
                $outputs[] = new ServiceGroupResourceAccessRuleOutput($rule->id->value, $rule->name);
            }
        }

        return $outputs;
    }
}
