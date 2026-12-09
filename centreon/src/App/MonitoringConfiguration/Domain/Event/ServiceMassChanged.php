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

namespace App\MonitoringConfiguration\Domain\Event;

use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\DroppedHostLinks;
use App\MonitoringConfiguration\Domain\Aggregate\Service\Service;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceCheckOptions;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceDataProcessing;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceExtendedInformations;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceName;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceNotifications;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceSchedulingOptions;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceCategory\ServiceCategoryId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceSeverity\ServiceSeverityId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplate\ServiceTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\Trap\TrapId;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Event\EventInterface;

/**
 * A service as a mass change saved it, with its own macros and its relations, which the activity log records.
 */
final readonly class ServiceMassChanged implements EventInterface
{
    /**
     * @param Collection<ServiceGroupId> $serviceGroupIds
     * @param Collection<ServiceCategoryId> $categoryIds
     * @param Collection<TrapId> $trapIds
     * @param ?PollerId $pollerId the poller of its host to flag, null when that host is disabled or has none
     * @param ?PollerId $previousPollerId the enabled previous host's poller, unless $pollerId already flags it
     * @param ?HostId $previousHostId the host the service left, null when it stayed
     */
    public function __construct(
        public ServiceId $serviceId,
        public ServiceName $name,
        public HostId $hostId,
        public bool $activated,
        public ?ServiceTemplateId $templateId,
        public ServiceCheckOptions $checkOptions,
        public ServiceSchedulingOptions $schedulingOptions,
        public ?ServiceNotifications $notifications,
        public ServiceDataProcessing $dataProcessing,
        public ?ServiceExtendedInformations $extendedInformations,
        public ?GraphTemplateId $graphTemplateId,
        public ?ServiceSeverityId $severityId,
        public Collection $serviceGroupIds,
        public Collection $categoryIds,
        public Collection $trapIds,
        public ?PollerId $pollerId,
        public int $creatorId,
        public ?PollerId $previousPollerId = null,
        public ?HostId $previousHostId = null,
        public DroppedHostLinks $droppedHostLinks = new DroppedHostLinks(),
        public \DateTimeImmutable $firedAt = new \DateTimeImmutable(),
    ) {
    }

    public static function of(
        Service $service,
        int $creatorId,
        ?PollerId $previousPollerId = null,
        ?HostId $previousHostId = null,
        DroppedHostLinks $droppedHostLinks = new DroppedHostLinks(),
    ): self {
        return new self(
            serviceId: $service->id(),
            name: $service->name,
            hostId: $service->hostId,
            activated: $service->activated,
            templateId: $service->templateId,
            checkOptions: $service->checkOptions,
            schedulingOptions: $service->schedulingOptions,
            notifications: $service->notifications,
            dataProcessing: $service->dataProcessing,
            extendedInformations: $service->extendedInformations,
            graphTemplateId: $service->graphTemplateId,
            severityId: $service->severityId,
            serviceGroupIds: $service->serviceGroupIds,
            categoryIds: $service->categoryIds,
            trapIds: $service->trapIds,
            pollerId: $service->pollerToFlag(),
            creatorId: $creatorId,
            previousPollerId: $previousPollerId,
            previousHostId: $previousHostId,
            droppedHostLinks: $droppedHostLinks,
        );
    }

    public function firedAt(): \DateTimeImmutable
    {
        return $this->firedAt;
    }
}
