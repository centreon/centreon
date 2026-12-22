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

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Reporting\Domain\Model\Availability\Availability;
use App\Reporting\Infrastructure\ApiPlatform\Resource\Availability\HostGroupAvailabilityResource;

/**
 * @implements ProviderInterface<HostGroupAvailabilityResource>
 */
final readonly class GetHostGroupAvailabilityProvider implements ProviderInterface
{
    public function __construct(
        private ReportingRequestResolver $requestResolver,
        private AvailabilityReports $reports,
        private ReportOutputs $outputs,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): HostGroupAvailabilityResource
    {
        $request = $this->requestResolver->resolve($context);
        $hostGroup = $this->reports->getHostGroup(UriVariables::id($uriVariables, 'hostGroupId'), $request);
        $hosts = $this->reports->averageHostOfHostGroup($hostGroup, $request);
        $availability = Availability::ofAverageMember($hosts, $request->duration);

        return new HostGroupAvailabilityResource(
            id: $hostGroup->id->value,
            name: $hostGroup->name,
            period: $this->outputs->period($request),
            memberCount: $hosts->count,
            statuses: [...$this->outputs->statuses($availability)],
            totalAlerts: $availability->totalAlerts,
        );
    }
}
