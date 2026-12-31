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

use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategory;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Event\HostCategoryCreated;
use App\MonitoringConfiguration\Domain\Exception\HostCategoryAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\HostNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\HostTemplateNotFoundException;
use App\MonitoringConfiguration\Domain\Repository\HostCategoryRepository;
use App\MonitoringConfiguration\Domain\Repository\HostRepository;
use App\MonitoringConfiguration\Domain\Repository\HostTemplateRepository;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Event\EventBus;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class CreateHostCategoryCommandHandler
{
    public function __construct(
        private HostCategoryRepository $repository,
        private HostRepository $hostRepository,
        private HostTemplateRepository $hostTemplateRepository,
        private AccessScopeResolver $accessScopes,
        private EventBus $eventBus,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws HostNotFoundException
     * @throws HostTemplateNotFoundException
     * @throws HostCategoryAlreadyExistsException
     */
    public function __invoke(CreateHostCategoryCommand $command): HostCategory
    {
        // References first: a restricted actor must not tell a taken name from a host out of their scope.
        $this->assertHostsExist($command->hostIds, $command->actor);
        $this->assertHostTemplatesExist($command->hostTemplateIds);

        if ($this->repository->isNameUsed($command->name)) {
            throw HostCategoryAlreadyExistsException::forName($command->name->value);
        }

        $hostCategory = new HostCategory(
            id: null,
            name: $command->name,
            alias: $command->alias,
            comment: $command->comment,
            isActivated: $command->activated,
            hostIds: $command->hostIds,
            hostTemplateIds: $command->hostTemplateIds,
        );
        $this->repository->add($hostCategory);

        $this->eventBus->fire(new HostCategoryCreated($hostCategory, $command->actor->userId->value, $this->clock->now()));

        return $hostCategory;
    }

    /**
     * ACL-scoped, as the legacy form only offers the hosts the actor can see. Unknown and inaccessible ids are not
     * told apart, and a host template resolves to nothing here.
     *
     * @param Collection<HostId> $hostIds
     *
     * @throws HostNotFoundException
     */
    private function assertHostsExist(Collection $hostIds, ActingUser $actor): void
    {
        if (count($hostIds) === 0) {
            return;
        }

        $missingIds = $this->accessScopes->hosts($actor, $hostIds)->missing(
            $hostIds,
            array_keys($this->hostRepository->findNamesByIds($hostIds)->toArray()),
        );

        if ($missingIds !== []) {
            throw new HostNotFoundException($missingIds, 'hostIds');
        }
    }

    /**
     * Never ACL-scoped: legacy has no access-group variant for host templates.
     *
     * @param Collection<HostTemplateId> $hostTemplateIds
     *
     * @throws HostTemplateNotFoundException
     */
    private function assertHostTemplatesExist(Collection $hostTemplateIds): void
    {
        if (count($hostTemplateIds) === 0) {
            return;
        }

        $missingIds = array_values(array_diff(
            array_map(static fn (HostTemplateId $id): int => $id->value, $hostTemplateIds->toArray()),
            array_keys($this->hostTemplateRepository->findNamesByIds($hostTemplateIds)->toArray()),
        ));

        if ($missingIds !== []) {
            throw new HostTemplateNotFoundException($missingIds, 'hostTemplateIds');
        }
    }
}
