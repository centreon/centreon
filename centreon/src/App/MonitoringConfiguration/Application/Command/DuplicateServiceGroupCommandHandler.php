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

use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroup;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupName;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupDuplicated;
use App\MonitoringConfiguration\Domain\Exception\DuplicatedServiceGroupNameTooLongException;
use App\MonitoringConfiguration\Domain\Exception\ServiceGroupAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\ServiceGroupNotFoundException;
use App\MonitoringConfiguration\Domain\Repository\ServiceGroupRepository;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Repository\ResourceAccessRepository;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Event\EventBus;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommandHandler]
final readonly class DuplicateServiceGroupCommandHandler
{
    private const MAX_NAME_ATTEMPTS = 999;

    public function __construct(
        private ServiceGroupRepository $repository,
        private ResourceAccessRepository $resourceAccessRepository,
        private EventBus $eventBus,
        private ClockInterface $clock,
        #[Autowire(env: 'bool:default::IS_CLOUD_PLATFORM')]
        private bool $isCloudPlatform = false,
    ) {
    }

    /**
     * The copy holds every service and template pair row of its source, those the actor does not see included, and
     * joins the ACL resources of its source; on a Cloud platform, the rules of its source then give access to it.
     */
    public function __invoke(DuplicateServiceGroupCommand $command): void
    {
        $source = $this->repository->findOne($command->id, $command->actor);
        if (! $source instanceof ServiceGroup) {
            throw new ServiceGroupNotFoundException([$command->id->value]);
        }

        $copy = $source->duplicate($this->availableName($source->name));
        $this->repository->add($copy);
        $this->resourceAccessRepository->duplicateServiceGroupAccess($command->id, $copy->id());

        $this->eventBus->fire(ServiceGroupDuplicated::of(
            $copy,
            $command->id,
            $this->isCloudPlatform
                ? $this->resourceAccessRepository->findRuleIdsByServiceGroup($command->id)
                : new Collection([], AccessGroupId::class),
            $this->repository->findPollerIdsToFlag($copy->id()),
            $command->actor,
            $this->clock->now(),
        ));
    }

    /**
     * The source name with the first free `_<n>` suffix.
     */
    private function availableName(ServiceGroupName $sourceName): ServiceGroupName
    {
        for ($index = 1; $index <= self::MAX_NAME_ATTEMPTS; $index++) {
            $candidate = $sourceName->value . '_' . $index;
            // The suffix only grows: once it overflows, no later one fits either.
            if (mb_strlen($candidate) > ServiceGroupName::MAX_LENGTH) {
                throw DuplicatedServiceGroupNameTooLongException::forSourceName($sourceName->value);
            }

            $candidateName = new ServiceGroupName($candidate);
            if (! $this->repository->isNameUsed($candidateName)) {
                return $candidateName;
            }
        }

        throw ServiceGroupAlreadyExistsException::forExhaustedSuffixes($sourceName->value, self::MAX_NAME_ATTEMPTS);
    }
}
