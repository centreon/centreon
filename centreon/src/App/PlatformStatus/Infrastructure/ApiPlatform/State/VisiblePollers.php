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

namespace App\PlatformStatus\Infrastructure\ApiPlatform\State;

use App\MonitoringConfiguration\Domain\Aggregate\Poller\Poller;
use App\MonitoringConfiguration\Domain\Exception\PollerNotFoundException;
use App\MonitoringConfiguration\Domain\Repository\Criteria\PollerCriteria;
use App\MonitoringConfiguration\Domain\Repository\PollerRepository;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Domain\Collection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Webmozart\Assert\Assert;

/**
 * Which pollers the logged-in user may see the status of: the active ones their access rights give.
 */
final readonly class VisiblePollers
{
    public function __construct(
        private PollerRepository $repository,
        private Security $security,
        #[Autowire(env: 'bool:default::IS_CLOUD_PLATFORM')]
        private bool $isCloudPlatform = false,
    ) {
    }

    /**
     * @return Collection<Poller>
     */
    public function findAll(): Collection
    {
        return new Collection(iterator_to_array($this->repository->findAll($this->criteria())), Poller::class);
    }

    public function criteria(): PollerCriteria
    {
        $user = $this->security->getUser();
        Assert::isInstanceOf($user, CredentialUser::class);

        return PollerCriteria::forActor($user->credential->actingUser())
            ->withActiveOnly(true)
            ->withExcludeUnknownCentral($this->isCloudPlatform && ! $user->credential->hasUnrestrictedResourceAccess());
    }

    /**
     * @throws PollerNotFoundException when the poller does not exist, is disabled, or is not one the user may see
     */
    public function get(int $id): Poller
    {
        foreach ($this->findAll() as $poller) {
            if ($poller->id()->value === $id) {
                return $poller;
            }
        }

        throw new PollerNotFoundException(['poller_id' => $id], "Poller #{$id} not found");
    }
}
