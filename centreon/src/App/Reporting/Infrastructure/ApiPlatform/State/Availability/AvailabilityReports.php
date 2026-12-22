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

namespace App\Reporting\Infrastructure\ApiPlatform\State\Availability;

use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\Reporting\Domain\Exception\ReportedResourceNotFoundException;
use App\Reporting\Domain\Model\Availability\Availability;
use App\Reporting\Domain\Model\Availability\HostArchive;
use App\Reporting\Domain\Model\Availability\MembersArchive;
use App\Reporting\Domain\Model\Availability\ResourceTypeEnum;
use App\Reporting\Domain\Model\Availability\ServiceArchive;
use App\Reporting\Domain\Model\Resource\ReportedHost;
use App\Reporting\Domain\Model\Resource\ReportedHostGroup;
use App\Reporting\Domain\Model\Resource\ReportedService;
use App\Reporting\Domain\Model\Resource\ReportedServiceGroup;
use App\Reporting\Domain\Repository\Criteria\AvailabilityMemberCriteria;
use App\Reporting\Domain\Repository\HostAvailabilityRepository;
use App\Reporting\Domain\Repository\HostGroupAvailabilityRepository;
use App\Reporting\Domain\Repository\ServiceAvailabilityRepository;
use App\Reporting\Domain\Repository\ServiceGroupAvailabilityRepository;
use App\Shared\Domain\Collection;

/**
 * The reports the availability operations serve, each scoped to the acting user: a resource out of their access is
 * not found, and a set only counts the members they may see.
 */
final readonly class AvailabilityReports
{
    public function __construct(
        private HostAvailabilityRepository $hosts,
        private ServiceAvailabilityRepository $services,
        private HostGroupAvailabilityRepository $hostGroups,
        private ServiceGroupAvailabilityRepository $serviceGroups,
    ) {
    }

    /**
     * @throws ReportedResourceNotFoundException
     */
    public function getHost(int $hostId, ReportingRequest $request): ReportedHost
    {
        return $this->hosts->findHost(new HostId($hostId), $request->actor)
            ?? throw ReportedResourceNotFoundException::host($hostId);
    }

    /**
     * @throws ReportedResourceNotFoundException
     */
    public function getService(int $hostId, int $serviceId, ReportingRequest $request): ReportedService
    {
        return $this->services->findService(new HostId($hostId), new ServiceId($serviceId), $request->actor)
            ?? throw ReportedResourceNotFoundException::service($hostId, $serviceId);
    }

    /**
     * @throws ReportedResourceNotFoundException
     */
    public function getHostGroup(int $hostGroupId, ReportingRequest $request): ReportedHostGroup
    {
        return $this->hostGroups->findHostGroup(new HostGroupId($hostGroupId), $request->actor)
            ?? throw ReportedResourceNotFoundException::hostGroup($hostGroupId);
    }

    /**
     * @throws ReportedResourceNotFoundException
     */
    public function getServiceGroup(int $serviceGroupId, ReportingRequest $request): ReportedServiceGroup
    {
        return $this->serviceGroups->findServiceGroup(new ServiceGroupId($serviceGroupId), $request->actor)
            ?? throw ReportedResourceNotFoundException::serviceGroup($serviceGroupId);
    }

    public function ofHost(ReportedHost $host, ReportingRequest $request): Availability
    {
        return Availability::overPeriod($this->hosts->getArchiveTotals($host->id, $request->window), $request->duration);
    }

    public function ofService(ReportedService $service, ReportingRequest $request): Availability
    {
        return Availability::overPeriod(
            $this->services->getArchiveTotals($service->host->id, $service->id, $request->window),
            $request->duration,
        );
    }

    /**
     * Every member of the set, unpaged, for an export: a report reads their average.
     *
     * @return Collection<ServiceArchive>
     */
    public function servicesOfHost(ReportedHost $host, ReportingRequest $request): Collection
    {
        $members = $this->services->findHostServices($host->id, $this->memberCriteria(ResourceTypeEnum::Service, $request));

        return new Collection(iterator_to_array($members, false), ServiceArchive::class);
    }

    /**
     * @return Collection<HostArchive>
     */
    public function hostsOfHostGroup(ReportedHostGroup $hostGroup, ReportingRequest $request): Collection
    {
        $members = $this->hostGroups->findMembers($hostGroup->id, $this->memberCriteria(ResourceTypeEnum::Host, $request));

        return new Collection(iterator_to_array($members, false), HostArchive::class);
    }

    /**
     * @return Collection<ServiceArchive>
     */
    public function servicesOfServiceGroup(ReportedServiceGroup $serviceGroup, ReportingRequest $request): Collection
    {
        $members = $this->serviceGroups->findMembers($serviceGroup->id, $this->memberCriteria(ResourceTypeEnum::Service, $request));

        return new Collection(iterator_to_array($members, false), ServiceArchive::class);
    }

    /**
     * The availability of each member over the period.
     *
     * @param Collection<HostArchive>|Collection<ServiceArchive> $members
     *
     * @return Collection<Availability>
     */
    public function ofMembers(Collection $members, ReportingRequest $request): Collection
    {
        return new Collection(
            array_map(
                static fn (HostArchive|ServiceArchive $member): Availability => Availability::overPeriod($member->archive, $request->duration),
                $members->toArray(),
            ),
            Availability::class,
        );
    }

    /**
     * The average of the services of the host.
     */
    public function averageServiceOfHost(ReportedHost $host, ReportingRequest $request): MembersArchive
    {
        return $this->services->getHostServicesArchive($host->id, $request->actor, $request->window, $request->duration);
    }

    /**
     * The average of the hosts of the host group.
     */
    public function averageHostOfHostGroup(ReportedHostGroup $hostGroup, ReportingRequest $request): MembersArchive
    {
        return $this->hostGroups->getMembersArchive($hostGroup->id, $request->actor, $request->window, $request->duration);
    }

    /**
     * The average of the services of the service group.
     */
    public function averageServiceOfServiceGroup(ReportedServiceGroup $serviceGroup, ReportingRequest $request): MembersArchive
    {
        return $this->serviceGroups->getMembersArchive($serviceGroup->id, $request->actor, $request->window, $request->duration);
    }

    public function memberCriteria(ResourceTypeEnum $type, ReportingRequest $request): AvailabilityMemberCriteria
    {
        return AvailabilityMemberCriteria::forActor($type, $request->actor, $request->window);
    }
}
