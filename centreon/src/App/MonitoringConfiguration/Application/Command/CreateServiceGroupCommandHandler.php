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

namespace App\MonitoringConfiguration\Application\Command;

use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroup;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceTemplatePair;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupCreated;
use App\MonitoringConfiguration\Domain\Exception\MissingResourceAccessRuleException;
use App\MonitoringConfiguration\Domain\Exception\ResourceAccessRuleNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\ServiceGroupAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\ServiceNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\ServiceTemplatePairNotFoundException;
use App\MonitoringConfiguration\Domain\Model\ServiceChoice;
use App\MonitoringConfiguration\Domain\Model\ServiceTemplatePairChoice;
use App\MonitoringConfiguration\Domain\Repository\Criteria\ServiceChoiceCriteria;
use App\MonitoringConfiguration\Domain\Repository\Criteria\ServiceTemplatePairChoiceCriteria;
use App\MonitoringConfiguration\Domain\Repository\ServiceChoiceRepository;
use App\MonitoringConfiguration\Domain\Repository\ServiceGroupRepository;
use App\MonitoringConfiguration\Domain\Repository\ServiceTemplatePairChoiceRepository;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Repository\ResourceAccessRepository;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Event\EventBus;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommandHandler]
final readonly class CreateServiceGroupCommandHandler
{
    public function __construct(
        private ServiceGroupRepository $repository,
        private ServiceChoiceRepository $serviceChoiceRepository,
        private ServiceTemplatePairChoiceRepository $serviceTemplatePairChoiceRepository,
        private ResourceAccessRepository $resourceAccessRepository,
        private EventBus $eventBus,
        private ClockInterface $clock,
        #[Autowire(env: 'bool:default::IS_CLOUD_PLATFORM')]
        private bool $isCloudPlatform = false,
    ) {
    }

    public function __invoke(CreateServiceGroupCommand $command): ServiceGroup
    {
        // References first: a restricted actor must not tell a taken name from a reference out of their scope.
        $services = $this->resolveServices($command->serviceIds, $command->actor);
        $this->assertServiceTemplatePairsExist($command->serviceTemplates);
        $ruleIds = $this->isCloudPlatform
            ? $this->existingRuleIds($command->resourceAccessRuleIds)
            : new Collection([], AccessGroupId::class);

        if ($this->repository->isNameUsed($command->name)) {
            throw ServiceGroupAlreadyExistsException::forName($command->name->value);
        }

        $serviceGroup = ServiceGroup::create(
            name: $command->name,
            alias: $command->alias,
            geoCoordinates: $command->geoCoordinates,
            comment: $command->comment,
            isActivated: $command->activated,
            services: $services,
            serviceTemplates: $command->serviceTemplates,
        );
        $this->repository->add($serviceGroup);

        $this->eventBus->fire(ServiceGroupCreated::of(
            $serviceGroup,
            $ruleIds,
            $this->repository->findPollerIdsToFlag($serviceGroup->id()),
            $command->actor,
            $this->clock->now(),
        ));

        return $serviceGroup;
    }

    /**
     * Each service on the host the services selector offers it on to this actor.
     *
     * @param Collection<ServiceId> $serviceIds
     *
     * @return Collection<HostServicePair>
     */
    private function resolveServices(Collection $serviceIds, ActingUser $actor): Collection
    {
        if (count($serviceIds) === 0) {
            return new Collection([], HostServicePair::class);
        }

        $hostIds = [];
        foreach ($this->serviceChoiceRepository->findAll(ServiceChoiceCriteria::forActor($actor)->withServiceIds($serviceIds)) as $choice) {
            /** @var ServiceChoice $choice */
            $hostIds[$choice->id->value] = $choice->hostId;
        }

        $pairs = [];
        $missingIds = [];
        foreach ($serviceIds as $serviceId) {
            if (isset($hostIds[$serviceId->value])) {
                $pairs[] = new HostServicePair($hostIds[$serviceId->value], $serviceId);
            } else {
                $missingIds[] = $serviceId->value;
            }
        }

        if ($missingIds !== []) {
            throw new ServiceNotFoundException(array_values(array_unique($missingIds)), 'serviceIds');
        }

        return new Collection($pairs, HostServicePair::class);
    }

    /**
     * Pairs are not ACL-scoped.
     *
     * @param Collection<ServiceTemplatePair> $pairs
     */
    private function assertServiceTemplatePairsExist(Collection $pairs): void
    {
        if (count($pairs) === 0) {
            return;
        }

        $offered = [];
        foreach ($this->serviceTemplatePairChoiceRepository->findAll(ServiceTemplatePairChoiceCriteria::unscoped()->withPairs($pairs)) as $choice) {
            /** @var ServiceTemplatePairChoice $choice */
            $offered[$choice->hostTemplateId->value . '-' . $choice->serviceTemplateId->value] = true;
        }

        $missing = [];
        foreach ($pairs as $pair) {
            if (! isset($offered[$pair->hostTemplateId->value . '-' . $pair->serviceTemplateId->value])) {
                $missing[] = ['hostTemplateId' => $pair->hostTemplateId->value, 'serviceTemplateId' => $pair->serviceTemplateId->value];
            }
        }

        if ($missing !== []) {
            throw new ServiceTemplatePairNotFoundException($missing);
        }
    }

    /**
     * Existence only: whether the actor may use a rule depends on a permission, checked before the command is sent.
     *
     * @param Collection<AccessGroupId> $ruleIds
     *
     * @return Collection<AccessGroupId>
     */
    private function existingRuleIds(Collection $ruleIds): Collection
    {
        if (count($ruleIds) === 0) {
            throw new MissingResourceAccessRuleException();
        }

        $missingIds = array_values(array_unique(array_diff(
            array_map(static fn (AccessGroupId $id): int => $id->value, $ruleIds->toArray()),
            array_map(static fn (AccessGroupId $id): int => $id->value, $this->resourceAccessRepository->findExistingRuleIds($ruleIds)->toArray()),
        )));

        if ($missingIds !== []) {
            throw new ResourceAccessRuleNotFoundException($missingIds);
        }

        return $ruleIds;
    }
}
