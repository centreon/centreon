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

namespace App\MonitoringConfiguration\Application\Service;

use App\MonitoringConfiguration\Application\Command\ListChange;
use App\MonitoringConfiguration\Application\Command\ListChangeModeEnum;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceChoice\ServiceChoice;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroup;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceTemplatePair;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplate\ServiceTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplatePairChoice\ServiceTemplatePairChoice;
use App\MonitoringConfiguration\Domain\Exception\MissingResourceAccessRuleException;
use App\MonitoringConfiguration\Domain\Exception\ResourceAccessRuleGrantsEveryServiceGroupException;
use App\MonitoringConfiguration\Domain\Exception\ResourceAccessRuleNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\ServiceNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\ServiceTemplatePairNotFoundException;
use App\MonitoringConfiguration\Domain\Repository\Criteria\ServiceChoiceCriteria;
use App\MonitoringConfiguration\Domain\Repository\Criteria\ServiceTemplatePairChoiceCriteria;
use App\MonitoringConfiguration\Domain\Repository\HostRepository;
use App\MonitoringConfiguration\Domain\Repository\HostTemplateRepository;
use App\MonitoringConfiguration\Domain\Repository\ServiceChoiceRepository;
use App\MonitoringConfiguration\Domain\Repository\ServiceRepository;
use App\MonitoringConfiguration\Domain\Repository\ServiceTemplatePairChoiceRepository;
use App\MonitoringConfiguration\Domain\Repository\ServiceTemplateRepository;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Repository\ResourceAccessRepository;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;

/**
 * What a service group's relations become once a change is applied. A change only touches what the actor sees of the
 * group, as its detail shows it: a relation they cannot see, or whose host, service, template or rule has no name, is
 * kept, and cannot be removed.
 *
 * Each failure names the changed list: `serviceIds`, `serviceTemplates` or `resourceAccessRuleIds`, suffixed with
 * `ToAdd` or `ToRemove` for an addition or a removal.
 */
final readonly class ServiceGroupRelationsUpdater
{
    public function __construct(
        private ServiceChoiceRepository $serviceChoiceRepository,
        private ServiceTemplatePairChoiceRepository $serviceTemplatePairChoiceRepository,
        private ServiceRepository $serviceRepository,
        private HostRepository $hostRepository,
        private HostTemplateRepository $hostTemplateRepository,
        private ServiceTemplateRepository $serviceTemplateRepository,
        private ResourceAccessRepository $resourceAccessRepository,
        private AccessScopeResolver $accessScopes,
    ) {
    }

    /**
     * A given service the actor already sees in the group keeps its pairs, even when the services selector no longer
     * offers it; any other must be one the selector offers to the actor, and joins on the host it offers it on. A
     * removed service must be one the actor sees in the group, and leaves every pair the actor sees it on.
     *
     * @param ListChange<ServiceId> $change
     *
     * @throws ServiceNotFoundException
     *
     * @return Collection<HostServicePair>
     */
    public function services(ServiceGroup $serviceGroup, ListChange $change, ActingUser $actor): Collection
    {
        $criterion = $this->criterion('serviceIds', $change->mode);
        $stored = array_values($serviceGroup->services->toArray());
        $visibleKeys = [];
        $visibleServiceIds = [];
        foreach ($this->visibleServicePairs($serviceGroup->services, $actor) as $pair) {
            $visibleKeys[$this->servicePairKey($pair)] = true;
            $visibleServiceIds[$pair->serviceId->value] = true;
        }
        $changedIds = [];
        foreach ($change->values as $serviceId) {
            $changedIds[$serviceId->value] = true;
        }

        if ($change->mode === ListChangeModeEnum::Remove) {
            $unknownIds = array_values(array_diff(array_keys($changedIds), array_keys($visibleServiceIds)));
            if ($unknownIds !== []) {
                throw ServiceNotFoundException::notInServiceGroup($unknownIds, $criterion);
            }

            return new Collection(
                array_values(array_filter(
                    $stored,
                    fn (HostServicePair $pair): bool => ! isset($visibleKeys[$this->servicePairKey($pair)]) || ! isset($changedIds[$pair->serviceId->value]),
                )),
                HostServicePair::class,
            );
        }

        $newIds = array_values(array_filter(
            $change->values,
            static fn (ServiceId $serviceId): bool => ! isset($visibleServiceIds[$serviceId->value]),
        ));
        $offeredHostIds = $this->offeredHostIds($newIds, $actor, $criterion);
        $given = [];
        foreach ($newIds as $serviceId) {
            $given[] = new HostServicePair($offeredHostIds[$serviceId->value], $serviceId);
        }
        $kept = $change->mode === ListChangeModeEnum::Add
            ? $stored
            : array_values(array_filter(
                $stored,
                fn (HostServicePair $pair): bool => ! isset($visibleKeys[$this->servicePairKey($pair)]) || isset($changedIds[$pair->serviceId->value]),
            ));

        return new Collection([...$kept, ...$given], HostServicePair::class);
    }

    /**
     * The services the actor sees in the group, as its detail shows them.
     *
     * @return list<int>
     */
    public function shownServiceIds(ServiceGroup $serviceGroup, ActingUser $actor): array
    {
        $ids = [];
        foreach ($this->visibleServicePairs($serviceGroup->services, $actor) as $pair) {
            $ids[$pair->serviceId->value] = $pair->serviceId->value;
        }

        return array_values($ids);
    }

    /**
     * A given pair the group does not hold yet must be one the template pairs selector offers. A removed pair must be
     * one the group holds with both its names.
     *
     * @param ListChange<ServiceTemplatePair> $change
     *
     * @throws ServiceTemplatePairNotFoundException
     *
     * @return Collection<ServiceTemplatePair>
     */
    public function serviceTemplates(ServiceGroup $serviceGroup, ListChange $change): Collection
    {
        $criterion = $this->criterion('serviceTemplates', $change->mode);
        $stored = [];
        foreach ($serviceGroup->serviceTemplates as $pair) {
            $stored[$this->templatePairKey($pair)] = $pair;
        }
        $named = $this->namedTemplatePairKeys($serviceGroup->serviceTemplates);
        $changed = [];
        foreach ($change->values as $pair) {
            $changed[$this->templatePairKey($pair)] = $pair;
        }

        if ($change->mode === ListChangeModeEnum::Remove) {
            $unknown = array_diff_key($changed, $named);
            if ($unknown !== []) {
                throw ServiceTemplatePairNotFoundException::notInServiceGroup($this->describe($unknown), $criterion);
            }

            return new Collection(array_values(array_diff_key($stored, $changed)), ServiceTemplatePair::class);
        }

        $this->assertOffered(array_diff_key($changed, $stored), $criterion);

        return new Collection(
            array_values($change->mode === ListChangeModeEnum::Add ? $stored + $changed : $changed + array_diff_key($stored, $named)),
            ServiceTemplatePair::class,
        );
    }

    /**
     * The given rules are ones the actor may give, as {@see ResourceAccessRuleGuard} checks first. A replacement keeps
     * the rules the actor cannot see; a removed rule must be one of the group's rules with a name. A rule granting all
     * service groups can be neither removed nor left out of a replacement: the group would keep it. At least one rule
     * remains.
     *
     * @param ListChange<AccessGroupId> $change
     * @param bool $mayGiveEveryRule whether the actor sees every rule, not only the ones they are a member of
     *
     * @throws ResourceAccessRuleNotFoundException
     * @throws ResourceAccessRuleGrantsEveryServiceGroupException
     * @throws MissingResourceAccessRuleException
     *
     * @return Collection<AccessGroupId>
     */
    public function resourceAccessRuleIds(ServiceGroupId $id, ListChange $change, ActingUser $actor, bool $mayGiveEveryRule): Collection
    {
        $criterion = $this->criterion('resourceAccessRuleIds', $change->mode);
        $stored = $this->keyedRuleIds($this->resourceAccessRepository->findRuleIdsByServiceGroup($id)->toArray());
        $named = [];
        foreach ($this->resourceAccessRepository->findRulesByServiceGroup($id) as $rule) {
            $named[$rule->id->value] = $rule->id;
        }
        $changed = $this->keyedRuleIds($change->values);
        $grantingAllGroups = $this->keyedRuleIds($this->resourceAccessRepository->findRuleIdsGrantingAllServiceGroups()->toArray());

        if ($change->mode === ListChangeModeEnum::Remove) {
            $unknownIds = array_keys(array_diff_key($changed, $named));
            if ($unknownIds !== []) {
                throw ResourceAccessRuleNotFoundException::notInServiceGroup($unknownIds, $criterion);
            }
            $this->assertNoneGrantsAllGroups($changed, $grantingAllGroups, $criterion);
            $ruleIds = array_diff_key($stored, $changed);
        } elseif ($change->mode === ListChangeModeEnum::Add) {
            $ruleIds = $stored + $changed;
        } else {
            $visible = $this->visibleRuleIds($named, $actor, $mayGiveEveryRule);
            $this->assertNoneGrantsAllGroups(array_diff_key($visible, $changed), $grantingAllGroups, $criterion);
            $ruleIds = $changed + array_diff_key($stored, $visible);
        }

        if ($ruleIds === []) {
            throw new MissingResourceAccessRuleException($criterion);
        }

        return new Collection(array_values($ruleIds), AccessGroupId::class);
    }

    /**
     * @param Collection<HostServicePair> $pairs
     *
     * @return list<HostServicePair>
     */
    private function visibleServicePairs(Collection $pairs, ActingUser $actor): array
    {
        if (count($pairs) === 0) {
            return [];
        }

        $visible = array_values($this->serviceRepository->findVisiblePairs($pairs, $actor)->toArray());
        $hostIds = [];
        $serviceIds = [];
        foreach ($visible as $pair) {
            $hostIds[$pair->hostId->value] = $pair->hostId;
            $serviceIds[$pair->serviceId->value] = $pair->serviceId;
        }
        $hostNames = $this->hostRepository->findStoredNamesByIds(new Collection(array_values($hostIds), HostId::class));
        $serviceNames = $this->serviceRepository->findStoredNamesByIds(new Collection(array_values($serviceIds), ServiceId::class));

        return array_values(array_filter(
            $visible,
            static fn (HostServicePair $pair): bool => isset($hostNames[$pair->hostId->value], $serviceNames[$pair->serviceId->value]),
        ));
    }

    /**
     * @param list<ServiceId> $serviceIds
     *
     * @throws ServiceNotFoundException
     *
     * @return array<int, HostId> indexed by service id
     */
    private function offeredHostIds(array $serviceIds, ActingUser $actor, string $criterion): array
    {
        if ($serviceIds === []) {
            return [];
        }

        $hostIds = [];
        $criteria = ServiceChoiceCriteria::forActor($actor)->withServiceIds(new Collection($serviceIds, ServiceId::class));
        foreach ($this->serviceChoiceRepository->findAll($criteria) as $choice) {
            /** @var ServiceChoice $choice */
            $hostIds[$choice->id->value] = $choice->hostId;
        }

        $missingIds = [];
        foreach ($serviceIds as $serviceId) {
            if (! isset($hostIds[$serviceId->value])) {
                $missingIds[$serviceId->value] = $serviceId->value;
            }
        }
        if ($missingIds !== []) {
            throw new ServiceNotFoundException(array_values($missingIds), $criterion);
        }

        return $hostIds;
    }

    /**
     * @param Collection<ServiceTemplatePair> $pairs
     *
     * @return array<string, true>
     */
    private function namedTemplatePairKeys(Collection $pairs): array
    {
        if (count($pairs) === 0) {
            return [];
        }

        $hostTemplateIds = [];
        $serviceTemplateIds = [];
        foreach ($pairs as $pair) {
            $hostTemplateIds[$pair->hostTemplateId->value] = $pair->hostTemplateId;
            $serviceTemplateIds[$pair->serviceTemplateId->value] = $pair->serviceTemplateId;
        }
        $hostTemplateNames = $this->hostTemplateRepository
            ->findNamesByIds(new Collection(array_values($hostTemplateIds), HostTemplateId::class))->toArray();
        $serviceTemplateNames = $this->serviceTemplateRepository
            ->findNamesByIds(new Collection(array_values($serviceTemplateIds), ServiceTemplateId::class))->toArray();

        $named = [];
        foreach ($pairs as $pair) {
            if (isset($hostTemplateNames[$pair->hostTemplateId->value], $serviceTemplateNames[$pair->serviceTemplateId->value])) {
                $named[$this->templatePairKey($pair)] = true;
            }
        }

        return $named;
    }

    /**
     * @param array<string, ServiceTemplatePair> $pairs
     *
     * @throws ServiceTemplatePairNotFoundException
     */
    private function assertOffered(array $pairs, string $criterion): void
    {
        if ($pairs === []) {
            return;
        }

        $criteria = ServiceTemplatePairChoiceCriteria::unscoped()->withPairs(new Collection(array_values($pairs), ServiceTemplatePair::class));
        foreach ($this->serviceTemplatePairChoiceRepository->findAll($criteria) as $choice) {
            /** @var ServiceTemplatePairChoice $choice */
            unset($pairs[$choice->hostTemplateId->value . '-' . $choice->serviceTemplateId->value]);
        }

        if ($pairs !== []) {
            throw new ServiceTemplatePairNotFoundException($this->describe($pairs), $criterion);
        }
    }

    /**
     * @param array<int, AccessGroupId> $named
     *
     * @return array<int, AccessGroupId>
     */
    private function visibleRuleIds(array $named, ActingUser $actor, bool $mayGiveEveryRule): array
    {
        if ($mayGiveEveryRule) {
            return $named;
        }

        $scope = $this->accessScopes->resourceAccessRules($actor);

        return array_filter($named, static fn (AccessGroupId $id): bool => $scope->allows($id));
    }

    /**
     * @param array<int, AccessGroupId> $leftRuleIds the rules the change takes from the group, by rule id
     * @param array<int, AccessGroupId> $grantingAllGroups by rule id
     *
     * @throws ResourceAccessRuleGrantsEveryServiceGroupException
     */
    private function assertNoneGrantsAllGroups(array $leftRuleIds, array $grantingAllGroups, string $criterion): void
    {
        $ids = array_keys(array_intersect_key($leftRuleIds, $grantingAllGroups));
        if ($ids !== []) {
            sort($ids);

            throw new ResourceAccessRuleGrantsEveryServiceGroupException($ids, $criterion);
        }
    }

    /**
     * @param array<array-key, AccessGroupId> $ids
     *
     * @return array<int, AccessGroupId>
     */
    private function keyedRuleIds(array $ids): array
    {
        $keyed = [];
        foreach ($ids as $id) {
            $keyed[$id->value] ??= $id;
        }

        return $keyed;
    }

    /**
     * @param array<string, ServiceTemplatePair> $pairs
     *
     * @return list<array{hostTemplateId: int, serviceTemplateId: int}>
     */
    private function describe(array $pairs): array
    {
        return array_values(array_map(
            static fn (ServiceTemplatePair $pair): array => ['hostTemplateId' => $pair->hostTemplateId->value, 'serviceTemplateId' => $pair->serviceTemplateId->value],
            $pairs,
        ));
    }

    private function criterion(string $list, ListChangeModeEnum $mode): string
    {
        return $list . match ($mode) {
            ListChangeModeEnum::Replace => '',
            ListChangeModeEnum::Add => 'ToAdd',
            ListChangeModeEnum::Remove => 'ToRemove',
        };
    }

    private function servicePairKey(HostServicePair $pair): string
    {
        return $pair->hostId->value . '-' . $pair->serviceId->value;
    }

    private function templatePairKey(ServiceTemplatePair $pair): string
    {
        return $pair->hostTemplateId->value . '-' . $pair->serviceTemplateId->value;
    }
}
