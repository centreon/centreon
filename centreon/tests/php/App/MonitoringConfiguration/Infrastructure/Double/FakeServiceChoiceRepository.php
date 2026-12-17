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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Double;

use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceChoice\ServiceChoice;
use App\MonitoringConfiguration\Domain\Repository\Criteria\ServiceChoiceCriteria;
use App\MonitoringConfiguration\Domain\Repository\ServiceChoiceRepository;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Collection;

final class FakeServiceChoiceRepository implements ServiceChoiceRepository
{
    /** @var list<ServiceChoice> what an actor whose access is unrestricted is offered */
    public array $choices = [];

    /** @var list<int> service ids never offered to an actor whose access is restricted */
    public array $hiddenFromRestrictedActorIds = [];

    public function findAll(ServiceChoiceCriteria $criteria): Collection
    {
        $isRestricted = ! $criteria->accessScope(
            static fn (ActingUser $actor): AccessScope => $actor->hasUnrestrictedResourceAccess()
                ? AccessScope::unrestricted(AccessGroupId::class)
                : AccessScope::restrictedTo(AccessGroupId::class, []),
            AccessGroupId::class,
        )->isUnrestricted();
        $serviceIds = $criteria->getServiceIds() instanceof Collection
            ? array_map(static fn (ServiceId $id): int => $id->value, $criteria->getServiceIds()->toArray())
            : null;

        return new Collection(
            array_values(array_filter(
                $this->choices,
                fn (ServiceChoice $choice): bool => ! ($isRestricted && in_array($choice->id->value, $this->hiddenFromRestrictedActorIds, true))
                    && ($serviceIds === null || in_array($choice->id->value, $serviceIds, true)),
            )),
            ServiceChoice::class,
        );
    }

    public function countAll(ServiceChoiceCriteria $criteria): int
    {
        return count($this->findAll($criteria));
    }
}
