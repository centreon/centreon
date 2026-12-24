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

namespace App\Security\Infrastructure\EventHandler;

use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\Service;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupCreated;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupDeleted;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupDisabled;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupDuplicated;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupEnabled;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupUpdated;
use App\MonitoringConfiguration\Domain\Event\ServiceMassChanged;
use App\MonitoringConfiguration\Domain\Event\ServiceUpdated;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Repository\AccessGroupRepository;
use App\Security\Domain\Repository\ResourceAccessRepository;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Domain\Aggregate\AclScopedInterface;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\Aggregate\AggregateRootId;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Event\AggregateCreated;
use App\Shared\Domain\Event\AggregateDeleted;
use App\Shared\Domain\Event\AggregateDuplicated;
use App\Shared\Domain\Event\AggregateUpdated;
use App\Shared\Domain\Event\AsEventHandler;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Webmozart\Assert\Assert;

/**
 * Reacts to the create, change or deletion of any ACL-scoped resource (see {@see AclScopedInterface}):
 * its visibility may differ, so the ACL tables are flagged for the `centAcl` cron to recompute
 * `centreon_acl` (else e.g. a disabled or deleted host lingers there until some flag is raised). An
 * admin flags all resources; a non-admin flags their own access groups.
 *
 * Seeding `centreon_acl` directly (which grants access) happens on creation, so a non-admin
 * creator sees their new resource without waiting for the cron, and when a non-admin moves a service to
 * another host, so they keep seeing it there. When a non-admin saves a service, every Access Group the cache grants
 * it on its current host or on a host the save unlinked it from is flagged too: a removed service group or category,
 * or a dropped host link, can leave them a stale pair the cron only rebuilds for a flagged group. On a later
 * enable/disable, or on a deletion, the flag alone drives the recompute — the cron purges stale rows for a deleted
 * resource.
 * Caught via the {@see AggregateUpdated} supertype (enable/disable) and {@see AggregateDeleted}.
 *
 * A duplication ({@see AggregateDuplicated}) only flags: the copy's own ACL scope is seeded from the
 * source by the duplication handler, so there is nothing to grant to the current user here (the grant
 * is gated on {@see AggregateCreated}). A batch duplication carries an array aggregate, which the
 * {@see AclScopedInterface} guard below skips; only the single-aggregate form (e.g. HostDuplicated) is
 * handled here.
 *
 * A service group created on-premise by a non-admin joins every active ACL resource of the creator's active Access
 * Groups; on a Cloud platform, its resource access rules alone give access to it. Its other changes only flag: the
 * actor's Access Groups and every ACL resource holding the group.
 */
#[AsEventHandler]
final readonly class ReloadAclEventHandler
{
    public function __construct(
        private Security $security,
        private AccessGroupRepository $accessGroupRepository,
        private ResourceAccessRepository $resourceAccessRepository,
        private LoggerInterface $logger,
        #[Autowire(env: 'bool:default::IS_CLOUD_PLATFORM')]
        private bool $isCloudPlatform = false,
    ) {
    }

    /**
     * @param AggregateCreated|AggregateUpdated|AggregateDeleted|AggregateDuplicated<covariant AggregateRoot<AggregateRootId>>|ServiceMassChanged|ServiceGroupCreated|ServiceGroupUpdated|ServiceGroupEnabled|ServiceGroupDisabled|ServiceGroupDeleted|ServiceGroupDuplicated $event
     */
    public function __invoke(
        AggregateCreated|AggregateUpdated|AggregateDeleted|AggregateDuplicated|ServiceMassChanged|ServiceGroupCreated|ServiceGroupUpdated|ServiceGroupEnabled|ServiceGroupDisabled|ServiceGroupDeleted|ServiceGroupDuplicated $event,
    ): void {
        if ($event instanceof ServiceGroupCreated || $event instanceof ServiceGroupUpdated || $event instanceof ServiceGroupEnabled || $event instanceof ServiceGroupDisabled) {
            $this->reloadForServiceGroup($event);

            return;
        }

        if ($event instanceof ServiceGroupDeleted || $event instanceof ServiceGroupDuplicated) {
            $this->reloadForServiceGroup($event);

            return;
        }

        if (! $event instanceof ServiceMassChanged && ! $event->aggregate instanceof AclScopedInterface) {
            return;
        }

        $credentialUser = $this->security->getUser();
        Assert::isInstanceOf($credentialUser, CredentialUser::class);

        if ($credentialUser->credential->hasUnrestrictedResourceAccess()) {
            $this->resourceAccessRepository->flagAllResourcesAsChanged();

            return;
        }

        $accessGroupIds = $this->accessGroupRepository->findActiveGroupIdsForUser($credentialUser->credential->userId);
        if (count($accessGroupIds) > 0) {
            if ($event instanceof ServiceMassChanged) {
                if ($event->previousHostId instanceof HostId) {
                    $this->resourceAccessRepository->grantServiceAccess($event->hostId, $event->serviceId, $accessGroupIds);
                }
            } elseif (
                $event->aggregate instanceof AclScopedInterface
                && ($event instanceof AggregateCreated || ($event instanceof ServiceUpdated && $event->previousHostId instanceof HostId))
            ) {
                $this->resourceAccessRepository->grantResourceAccess($event->aggregate, $accessGroupIds);
            }
        }

        $groupIdsToFlag = $this->withGroupsGrantingTheService($accessGroupIds, $event);
        if (count($groupIdsToFlag) > 0) {
            $this->accessGroupRepository->flagGroupsAsChanged($groupIdsToFlag);
        }
    }

    private function reloadForServiceGroup(ServiceGroupCreated|ServiceGroupUpdated|ServiceGroupEnabled|ServiceGroupDisabled|ServiceGroupDeleted|ServiceGroupDuplicated $event): void
    {
        if ($event->actor->hasUnrestrictedResourceAccess()) {
            $this->resourceAccessRepository->flagAllResourcesAsChanged();

            return;
        }

        if (! $event instanceof ServiceGroupCreated) {
            // Other Access Groups may hold the group: they must lose or gain what the change moved too.
            $this->resourceAccessRepository->flagResourcesHoldingServiceGroup($event->id);
        }

        $accessGroupIds = $this->accessGroupRepository->findActiveGroupIdsForUser($event->actor->userId);
        if (count($accessGroupIds) === 0) {
            if ($event instanceof ServiceGroupCreated && ! $this->isCloudPlatform) {
                $this->warnTheCreatorCannotSeeIt($event);
            }

            return;
        }

        if (
            $event instanceof ServiceGroupCreated
            && ! $this->isCloudPlatform
            && $this->resourceAccessRepository->grantServiceGroupAccess($event->id, $accessGroupIds) === 0
        ) {
            $this->warnTheCreatorCannotSeeIt($event);
        }
        $this->accessGroupRepository->flagGroupsAsChanged($accessGroupIds);
    }

    /**
     * As in legacy and Core, the creation still succeeds: the creator's Access Groups hold no active ACL resource the
     * group could join, so they cannot read the group they created.
     */
    private function warnTheCreatorCannotSeeIt(ServiceGroupCreated $event): void
    {
        $this->logger->warning('The new service group joined no ACL resource of its creator, who cannot see it.', [
            'service_group_id' => $event->id->value,
            'user_id' => $event->actor->userId->value,
        ]);
    }

    /**
     * @param Collection<AccessGroupId> $accessGroupIds
     * @param AggregateCreated|AggregateUpdated|AggregateDeleted|AggregateDuplicated<covariant AggregateRoot<AggregateRootId>>|ServiceMassChanged $event
     *
     * @return Collection<AccessGroupId> $accessGroupIds, then the other groups the cache grants the service on its
     *                                   current host or a host it left, each once
     */
    private function withGroupsGrantingTheService(
        Collection $accessGroupIds,
        AggregateCreated|AggregateUpdated|AggregateDeleted|AggregateDuplicated|ServiceMassChanged $event,
    ): Collection {
        if ($event instanceof ServiceMassChanged) {
            $serviceId = $event->serviceId;
            $hostId = $event->hostId;
        } elseif ($event instanceof ServiceUpdated && $event->aggregate instanceof Service) {
            $serviceId = $event->aggregate->id();
            $hostId = $event->aggregate->hostId;
        } else {
            return $accessGroupIds;
        }

        $hostIds = [$hostId, ...$event->droppedHostLinks->hostIds];
        if ($event->previousHostId instanceof HostId) {
            $hostIds[] = $event->previousHostId;
        }

        $grantingGroupIds = $this->resourceAccessRepository->findAccessGroupIdsGrantingService(
            $serviceId,
            new Collection($hostIds, HostId::class),
        );
        $groupIds = [];
        foreach ([...$accessGroupIds->toArray(), ...$grantingGroupIds->toArray()] as $groupId) {
            $groupIds[$groupId->value] ??= $groupId;
        }

        return new Collection(array_values($groupIds), AccessGroupId::class);
    }
}
