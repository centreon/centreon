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

namespace App\MonitoringConfiguration\Application\EventHandler;

use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Event\HostMassChanged;
use App\MonitoringConfiguration\Domain\Event\HostUpdated;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupCreated;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupDeleted;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupDisabled;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupDuplicated;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupEnabled;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupUpdated;
use App\MonitoringConfiguration\Domain\Event\ServiceMassChanged;
use App\MonitoringConfiguration\Domain\Event\ServiceUpdated;
use App\MonitoringConfiguration\Domain\Repository\PollerRepository;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\Aggregate\AggregateRootId;
use App\Shared\Domain\Aggregate\PollerScopedInterface;
use App\Shared\Domain\Event\AggregateCreated;
use App\Shared\Domain\Event\AggregateDeleted;
use App\Shared\Domain\Event\AggregateDuplicated;
use App\Shared\Domain\Event\AggregateUpdated;
use App\Shared\Domain\Event\AsEventHandler;

/**
 * Reacts to the creation, update, deletion or duplication of any poller-scoped resource (see
 * {@see PollerScopedInterface}): the owning poller's configuration just changed, so its
 * `nagios_server.updated` flag must be raised, or the monitoring engine keeps running on stale
 * configuration until something else touches it. Reacting to the {@see AggregateUpdated} supertype
 * also catches its enable/disable specializations. {@see ServiceMassChanged} and {@see ServiceUpdated} also carry
 * the pollers of the host links a save dropped. A service group spans many pollers: its events carry them.
 */
#[AsEventHandler]
final readonly class FlagPollerChangedEventHandler
{
    public function __construct(
        private PollerRepository $pollerRepository,
    ) {
    }

    /**
     * @param AggregateCreated|AggregateUpdated|AggregateDeleted|AggregateDuplicated<covariant AggregateRoot<AggregateRootId>>|ServiceMassChanged|ServiceGroupCreated|ServiceGroupUpdated|ServiceGroupEnabled|ServiceGroupDisabled|ServiceGroupDeleted|ServiceGroupDuplicated $event
     */
    public function __invoke(
        AggregateCreated|AggregateUpdated|AggregateDeleted|AggregateDuplicated|ServiceMassChanged|ServiceGroupCreated|ServiceGroupUpdated|ServiceGroupEnabled|ServiceGroupDisabled|ServiceGroupDeleted|ServiceGroupDuplicated $event,
    ): void {
        if ($event instanceof ServiceGroupCreated || $event instanceof ServiceGroupEnabled || $event instanceof ServiceGroupDisabled) {
            foreach ($event->pollerIds as $pollerId) {
                $this->pollerRepository->flagIdAsChanged($pollerId);
            }

            return;
        }

        if ($event instanceof ServiceGroupDuplicated) {
            foreach ($event->pollerIds as $pollerId) {
                $this->pollerRepository->flagIdAsChanged($pollerId);
            }

            return;
        }

        if ($event instanceof ServiceGroupDeleted) {
            foreach ($event->previousPollerIds as $pollerId) {
                $this->pollerRepository->flagIdAsChanged($pollerId);
            }

            return;
        }

        if ($event instanceof ServiceGroupUpdated) {
            $pollerIds = [];
            foreach ([...$event->previousPollerIds->toArray(), ...$event->pollerIds->toArray()] as $pollerId) {
                $pollerIds[$pollerId->value] ??= $pollerId;
            }
            foreach ($pollerIds as $pollerId) {
                $this->pollerRepository->flagIdAsChanged($pollerId);
            }

            return;
        }

        if ($event instanceof ServiceMassChanged) {
            foreach ([$event->pollerId, $event->previousPollerId, ...$event->droppedHostLinks->pollerIds] as $pollerId) {
                if ($pollerId instanceof PollerId) {
                    $this->pollerRepository->flagIdAsChanged($pollerId);
                }
            }

            return;
        }

        if (! $event->aggregate instanceof PollerScopedInterface) {
            return;
        }

        $this->pollerRepository->flagAsChanged($event->aggregate);

        // On a move to another poller, the previous one must be regenerated too, or it keeps monitoring a
        // host (or a service moved to another host) it no longer owns. These events carry the previous poller only
        // when it actually changed.
        if (($event instanceof HostMassChanged || $event instanceof HostUpdated || $event instanceof ServiceUpdated)
            && $event->previousPollerId instanceof PollerId
        ) {
            $this->pollerRepository->flagIdAsChanged($event->previousPollerId);
        }

        if ($event instanceof ServiceUpdated) {
            foreach ($event->droppedHostLinks->pollerIds as $pollerId) {
                $this->pollerRepository->flagIdAsChanged($pollerId);
            }
        }
    }
}
