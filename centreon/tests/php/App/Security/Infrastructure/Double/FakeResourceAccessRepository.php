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

namespace Tests\App\Security\Infrastructure\Double;

use App\MonitoringConfiguration\Domain\Aggregate\ContactGroup\ContactGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryId;
use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\HostSeverity\HostSeverityId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\NotificationContact\NotificationContactId;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceCategory\ServiceCategoryId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceSeverity\ServiceSeverityId;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\ResourceAccessRule;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Repository\ResourceAccessRepository;
use App\Shared\Domain\Aggregate\AclScopedInterface;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\Aggregate\AggregateRootId;
use App\Shared\Domain\Collection;

final class FakeResourceAccessRepository implements ResourceAccessRepository
{
    /** @var AccessScope<PollerId> */
    public AccessScope $pollerScope;

    /** @var array<string, int> how many times each `find*AccessScope()` lookup ran */
    public array $lookups = [];

    /** @var AccessScope<HostGroupId> */
    public AccessScope $hostGroupScope;

    /** @var AccessScope<ServiceGroupId> */
    public AccessScope $serviceGroupScope;

    /** @var AccessScope<ServiceCategoryId> */
    public AccessScope $serviceCategoryScope;

    /** @var AccessScope<ServiceSeverityId> */
    public AccessScope $serviceSeverityScope;

    /** @var AccessScope<MediaDirectoryId> */
    public AccessScope $imageFolderScope;

    /** @var AccessScope<HostCategoryId> */
    public AccessScope $hostCategoryScope;

    /** @var AccessScope<HostSeverityId> */
    public AccessScope $hostSeverityScope;

    /** @var Collection<NotificationContactId> always restricted, as contacts carry no "all contacts" ACL flag */
    public Collection $accessibleContactIds;

    /** @var Collection<ContactGroupId> always restricted, as contact groups carry no "all contact groups" ACL flag */
    public Collection $accessibleContactGroupIds;

    /** @var Collection<HostId> always restricted, as hosts follow the real-time ACL cache */
    public Collection $accessibleHostIds;

    /** @var Collection<AccessGroupId> the actor's active Access Groups, which scope services */
    public Collection $activeAccessGroupIds;

    /** @var list<array{resource: AggregateRoot<AggregateRootId>&AclScopedInterface, accessGroupIds: list<int>}> */
    public array $grantedAccess = [];

    /** @var list<array{hostId: int, serviceId: int, accessGroupIds: list<int>}> */
    public array $grantedServiceAccess = [];

    /** @var array<int, array<int, list<int>>> service id => host id => the groups the real-time ACL cache grants the pair to */
    public array $grantedPairs = [];

    public bool $allResourcesFlaggedAsChanged = false;

    /** @var list<array{sourceHostId: int, newHostId: int}> */
    public array $duplicatedHostAccess = [];

    /** @var list<array{sourceHostId: int, newHostId: int}> */
    public array $duplicatedHostServiceAccess = [];

    public bool $duplicateHostAccessThrows = false;

    public bool $duplicateHostServiceAccessThrows = false;

    /** @var array<int, list<ResourceAccessRule>> service group id => its rules, in name order */
    public array $serviceGroupRules = [];

    /** @var array<int, list<int>> service group id => the ids of its rules, a rule without a name included */
    public array $serviceGroupRuleIds = [];

    /** @var list<int> the ids of the rules granting all service groups */
    public array $ruleIdsGrantingAllServiceGroups = [];

    /** @var list<int> the ids of the existing resource access rules */
    public array $ruleIds = [];

    /** @var list<array{serviceGroupId: int, accessGroupIds: list<int>}> */
    public array $grantedServiceGroupAccess = [];

    /** @var list<array{sourceServiceGroupId: int, newServiceGroupId: int}> */
    public array $duplicatedServiceGroupAccess = [];

    /** @var list<int> the service groups whose holding ACL resources were flagged, in call order */
    public array $flaggedServiceGroupHolders = [];

    /** What grantServiceGroupAccess() answers: the number of ACL resources the group joined */
    public int $serviceGroupJoinedResourceCount = 1;

    /** @var AccessScope<AccessGroupId> the rules the user is a member of */
    public AccessScope $resourceAccessRuleScope;

    public function __construct()
    {
        $this->pollerScope = AccessScope::unrestricted(PollerId::class);
        $this->hostGroupScope = AccessScope::unrestricted(HostGroupId::class);
        $this->serviceGroupScope = AccessScope::unrestricted(ServiceGroupId::class);
        $this->serviceCategoryScope = AccessScope::unrestricted(ServiceCategoryId::class);
        $this->serviceSeverityScope = AccessScope::unrestricted(ServiceSeverityId::class);
        $this->imageFolderScope = AccessScope::unrestricted(MediaDirectoryId::class);
        $this->hostCategoryScope = AccessScope::unrestricted(HostCategoryId::class);
        $this->hostSeverityScope = AccessScope::unrestricted(HostSeverityId::class);
        $this->accessibleContactIds = new Collection([], NotificationContactId::class);
        $this->accessibleContactGroupIds = new Collection([], ContactGroupId::class);
        $this->accessibleHostIds = new Collection([], HostId::class);
        $this->activeAccessGroupIds = new Collection([], AccessGroupId::class);
        $this->resourceAccessRuleScope = AccessScope::restrictedTo(AccessGroupId::class, []);
    }

    public function hasAccessToAllPollers(UserId $userId): bool
    {
        return $this->pollerScope->isUnrestricted();
    }

    public function hasAccessToPoller(PollerId $pollerId, UserId $userId): bool
    {
        return $this->pollerScope->allows($pollerId);
    }

    public function findHostSeverityAccessScope(UserId $userId): AccessScope
    {
        $this->lookups[__FUNCTION__] = ($this->lookups[__FUNCTION__] ?? 0) + 1;

        return $this->hostSeverityScope;
    }

    public function findHostCategoryAccessScope(UserId $userId): AccessScope
    {
        $this->lookups[__FUNCTION__] = ($this->lookups[__FUNCTION__] ?? 0) + 1;

        return $this->hostCategoryScope;
    }

    public function findPollerAccessScope(UserId $userId): AccessScope
    {
        $this->lookups[__FUNCTION__] = ($this->lookups[__FUNCTION__] ?? 0) + 1;

        return $this->pollerScope;
    }

    public function findHostGroupAccessScope(UserId $userId): AccessScope
    {
        $this->lookups[__FUNCTION__] = ($this->lookups[__FUNCTION__] ?? 0) + 1;

        return $this->hostGroupScope;
    }

    public function findServiceGroupAccessScope(UserId $userId): AccessScope
    {
        $this->lookups[__FUNCTION__] = ($this->lookups[__FUNCTION__] ?? 0) + 1;

        return $this->serviceGroupScope;
    }

    public function findServiceCategoryAccessScope(UserId $userId): AccessScope
    {
        $this->lookups[__FUNCTION__] = ($this->lookups[__FUNCTION__] ?? 0) + 1;

        return $this->serviceCategoryScope;
    }

    public function findServiceSeverityAccessScope(UserId $userId): AccessScope
    {
        $this->lookups[__FUNCTION__] = ($this->lookups[__FUNCTION__] ?? 0) + 1;

        return $this->serviceSeverityScope;
    }

    public function findContactAccessScope(UserId $userId): AccessScope
    {
        $this->lookups[__FUNCTION__] = ($this->lookups[__FUNCTION__] ?? 0) + 1;

        return AccessScope::restrictedTo(NotificationContactId::class, $this->accessibleContactIds);
    }

    public function findContactGroupAccessScope(UserId $userId): AccessScope
    {
        $this->lookups[__FUNCTION__] = ($this->lookups[__FUNCTION__] ?? 0) + 1;

        return AccessScope::restrictedTo(ContactGroupId::class, $this->accessibleContactGroupIds);
    }

    public function findHostAccessScope(UserId $userId, ?Collection $among = null): AccessScope
    {
        $this->lookups[__FUNCTION__] = ($this->lookups[__FUNCTION__] ?? 0) + 1;

        if (! $among instanceof Collection) {
            return AccessScope::restrictedTo(HostId::class, $this->accessibleHostIds);
        }

        $amongIds = array_map(static fn (HostId $id): int => $id->value, $among->toArray());

        return AccessScope::partiallyRestrictedTo(HostId::class, array_filter(
            $this->accessibleHostIds->toArray(),
            static fn (HostId $id): bool => in_array($id->value, $amongIds, true),
        ));
    }

    public function findServiceAccessGroupScope(UserId $userId): AccessScope
    {
        $this->lookups[__FUNCTION__] = ($this->lookups[__FUNCTION__] ?? 0) + 1;

        return AccessScope::restrictedTo(AccessGroupId::class, $this->activeAccessGroupIds);
    }

    public function findImageFolderAccessScope(UserId $userId): AccessScope
    {
        $this->lookups[__FUNCTION__] = ($this->lookups[__FUNCTION__] ?? 0) + 1;

        return $this->imageFolderScope;
    }

    public function grantResourceAccess(AggregateRoot&AclScopedInterface $resource, Collection $accessGroupIds): void
    {
        $this->grantedAccess[] = [
            'resource' => $resource,
            'accessGroupIds' => array_values(array_map(static fn ($id): int => $id->value, $accessGroupIds->toArray())),
        ];
    }

    public function grantServiceAccess(HostId $hostId, ServiceId $serviceId, Collection $accessGroupIds): void
    {
        $this->grantedServiceAccess[] = [
            'hostId' => $hostId->value,
            'serviceId' => $serviceId->value,
            'accessGroupIds' => array_values(array_map(static fn (AccessGroupId $id): int => $id->value, $accessGroupIds->toArray())),
        ];
    }

    public function findAccessGroupIdsGrantingService(ServiceId $serviceId, Collection $hostIds): Collection
    {
        $groupIds = [];
        foreach ($hostIds as $hostId) {
            $groupIds = [...$groupIds, ...$this->grantedPairs[$serviceId->value][$hostId->value] ?? []];
        }
        $groupIds = array_values(array_unique($groupIds));
        sort($groupIds);

        return new Collection(array_map(static fn (int $id): AccessGroupId => new AccessGroupId($id), $groupIds), AccessGroupId::class);
    }

    public function flagAllResourcesAsChanged(): void
    {
        $this->allResourcesFlaggedAsChanged = true;
    }

    public function duplicateHostAccess(HostId $sourceHostId, HostId $newHostId): void
    {
        if ($this->duplicateHostAccessThrows) {
            throw new \RuntimeException('duplicateHostAccess failed');
        }

        $this->duplicatedHostAccess[] = [
            'sourceHostId' => $sourceHostId->value,
            'newHostId' => $newHostId->value,
        ];
    }

    public function duplicateHostServiceAccess(HostId $sourceHostId, HostId $newHostId): void
    {
        if ($this->duplicateHostServiceAccessThrows) {
            throw new \RuntimeException('duplicateHostServiceAccess failed');
        }

        $this->duplicatedHostServiceAccess[] = [
            'sourceHostId' => $sourceHostId->value,
            'newHostId' => $newHostId->value,
        ];
    }

    public function findRulesByServiceGroup(ServiceGroupId $serviceGroupId): Collection
    {
        return new Collection($this->serviceGroupRules[$serviceGroupId->value] ?? [], ResourceAccessRule::class);
    }

    public function findResourceAccessRuleScope(UserId $userId): AccessScope
    {
        $this->lookups[__FUNCTION__] = ($this->lookups[__FUNCTION__] ?? 0) + 1;

        return $this->resourceAccessRuleScope;
    }

    public function findExistingRuleIds(Collection $ids): Collection
    {
        return new Collection(
            array_values(array_filter($ids->toArray(), fn (AccessGroupId $id): bool => in_array($id->value, $this->ruleIds, true))),
            AccessGroupId::class,
        );
    }

    public function grantServiceGroupAccess(ServiceGroupId $serviceGroupId, Collection $accessGroupIds): int
    {
        $this->grantedServiceGroupAccess[] = [
            'serviceGroupId' => $serviceGroupId->value,
            'accessGroupIds' => array_values(array_map(static fn (AccessGroupId $id): int => $id->value, $accessGroupIds->toArray())),
        ];

        return $this->serviceGroupJoinedResourceCount;
    }

    public function flagResourcesHoldingServiceGroup(ServiceGroupId $serviceGroupId): void
    {
        $this->flaggedServiceGroupHolders[] = $serviceGroupId->value;
    }

    public function findRuleIdsGrantingAllServiceGroups(): Collection
    {
        return new Collection(
            array_map(static fn (int $id): AccessGroupId => new AccessGroupId($id), $this->ruleIdsGrantingAllServiceGroups),
            AccessGroupId::class,
        );
    }

    public function findRuleIdsByServiceGroup(ServiceGroupId $serviceGroupId): Collection
    {
        return new Collection(
            array_map(static fn (int $id): AccessGroupId => new AccessGroupId($id), $this->serviceGroupRuleIds[$serviceGroupId->value] ?? []),
            AccessGroupId::class,
        );
    }

    public function duplicateServiceGroupAccess(ServiceGroupId $sourceServiceGroupId, ServiceGroupId $newServiceGroupId): void
    {
        $this->duplicatedServiceGroupAccess[] = [
            'sourceServiceGroupId' => $sourceServiceGroupId->value,
            'newServiceGroupId' => $newServiceGroupId->value,
        ];
    }
}
