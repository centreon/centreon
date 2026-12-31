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
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryName;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Event\HostCategoryDisabled;
use App\MonitoringConfiguration\Domain\Event\HostCategoryEnabled;
use App\MonitoringConfiguration\Domain\Event\HostCategoryUpdated;
use App\MonitoringConfiguration\Domain\Exception\HostCategoryAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\HostCategoryNotFoundException;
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
use App\Shared\Domain\NoValue;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class PatchHostCategoryCommandHandler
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
     * @throws HostCategoryNotFoundException
     * @throws HostNotFoundException
     * @throws HostTemplateNotFoundException
     * @throws HostCategoryAlreadyExistsException
     */
    public function __invoke(PatchHostCategoryCommand $command): HostCategory
    {
        // Actor-scoped: a category out of the scope is not told apart from a missing one.
        $category = $this->repository->findOne($command->id, $command->actor);
        if (! $category instanceof HostCategory) {
            throw new HostCategoryNotFoundException([$command->id->value]);
        }

        // References first: a restricted actor must not tell a taken name from a host out of their scope.
        $hostIds = $this->hostIds($category, $command);
        $hostTemplateIds = $this->hostTemplateIds($category, $command);
        if ($command->name instanceof HostCategoryName && $this->repository->isNameUsed($command->name, except: $command->id)) {
            throw HostCategoryAlreadyExistsException::forName($command->name->value);
        }

        $updated = $category->with(
            name: $command->name,
            alias: $command->alias,
            comment: $command->comment,
            isActivated: $command->activated,
            hostIds: $hostIds,
            hostTemplateIds: $hostTemplateIds,
        );
        $this->save($category, $updated, $command->actor);

        return $updated;
    }

    /**
     * ACL-scoped, as the legacy form: the hosts the actor cannot see stay linked, whatever the change.
     *
     * @throws HostNotFoundException
     *
     * @return NoValue|Collection<HostId>
     */
    private function hostIds(HostCategory $category, PatchHostCategoryCommand $command): NoValue|Collection
    {
        if (! $command->hostIds instanceof ListChange) {
            return new NoValue();
        }

        $change = $command->hostIds;
        $scope = $this->accessScopes->hosts(
            $command->actor,
            new Collection([...$category->hostIds->toArray(), ...$change->values], HostId::class),
        );
        if ($change->mode !== ListChangeModeEnum::Remove && $change->values !== []) {
            $requested = new Collection($change->values, HostId::class);
            $missingIds = $scope->missing($requested, array_keys($this->hostRepository->findNamesByIds($requested)->toArray()));
            if ($missingIds !== []) {
                throw new HostNotFoundException($missingIds, 'hostIds');
            }
        }

        return new Collection(
            $change->applyTo(array_values($category->hostIds->toArray()), static fn (HostId $id): int => $id->value, $scope->allows(...)),
            HostId::class,
        );
    }

    /**
     * Never ACL-scoped: legacy has no access-group variant for host templates.
     *
     * @throws HostTemplateNotFoundException
     *
     * @return NoValue|Collection<HostTemplateId>
     */
    private function hostTemplateIds(HostCategory $category, PatchHostCategoryCommand $command): NoValue|Collection
    {
        if (! $command->hostTemplateIds instanceof ListChange) {
            return new NoValue();
        }

        $change = $command->hostTemplateIds;
        if ($change->mode !== ListChangeModeEnum::Remove && $change->values !== []) {
            $missingIds = array_values(array_diff(
                array_map(static fn (HostTemplateId $id): int => $id->value, $change->values),
                array_keys($this->hostTemplateRepository->findNamesByIds(new Collection($change->values, HostTemplateId::class))->toArray()),
            ));
            if ($missingIds !== []) {
                throw new HostTemplateNotFoundException($missingIds, 'hostTemplateIds');
            }
        }

        return new Collection(
            $change->applyTo(array_values($category->hostTemplateIds->toArray()), static fn (HostTemplateId $id): int => $id->value),
            HostTemplateId::class,
        );
    }

    /**
     * As legacy: a change of the details is logged with all of them, an activation alone as a bare enable or disable.
     */
    private function save(HostCategory $before, HostCategory $after, ActingUser $actor): void
    {
        $actorId = $actor->userId->value;
        if (! $after->hasSameDetailsAs($before)) {
            $this->repository->update($after);
            $this->eventBus->fire(new HostCategoryUpdated($after, $actorId, $this->clock->now()));

            return;
        }

        if ($after->isActivated !== $before->isActivated) {
            $this->repository->updateActivationStatus($after->id(), $after->isActivated);
            $this->eventBus->fire($after->isActivated
                ? new HostCategoryEnabled($after, $actorId, $this->clock->now())
                : new HostCategoryDisabled($after, $actorId, $this->clock->now()));
        }
    }
}
