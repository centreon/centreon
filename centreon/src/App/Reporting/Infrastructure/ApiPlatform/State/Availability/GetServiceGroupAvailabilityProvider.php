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
use App\Reporting\Domain\Model\Availability\StatusAvailability;
use App\Reporting\Infrastructure\ApiPlatform\Resource\Availability\ReportingPeriodOutput;
use App\Reporting\Infrastructure\ApiPlatform\Resource\Availability\ServiceGroupAvailabilityResource;
use App\Reporting\Infrastructure\ApiPlatform\Resource\Availability\StatusAvailabilityOutput;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @implements ProviderInterface<ServiceGroupAvailabilityResource>
 */
final readonly class GetServiceGroupAvailabilityProvider implements ProviderInterface
{
    use StatusOutputsTrait;

    /**
     * @param TransformerInterface<StatusAvailability, StatusAvailabilityOutput> $statusTransformer
     * @param TransformerInterface<ReportingRequest, ReportingPeriodOutput> $periodTransformer
     */
    public function __construct(
        private ReportingRequestResolver $requestResolver,
        private AvailabilityReports $reports,
        #[Autowire(service: StatusAvailabilityOutputTransformer::class)]
        private TransformerInterface $statusTransformer,
        #[Autowire(service: ReportingPeriodOutputTransformer::class)]
        private TransformerInterface $periodTransformer,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ServiceGroupAvailabilityResource
    {
        $request = $this->requestResolver->resolve($context);
        $serviceGroup = $this->reports->getServiceGroup(UriVariables::id($uriVariables, 'serviceGroupId'), $request);
        $services = $this->reports->averageServiceOfServiceGroup($serviceGroup, $request);
        $availability = Availability::ofAverageMember($services, $request->duration);

        return new ServiceGroupAvailabilityResource(
            id: $serviceGroup->id->value,
            name: $serviceGroup->name,
            period: $this->periodTransformer->transform($request),
            memberCount: $services->count,
            statuses: $this->statusOutputs($availability),
            totalAlerts: $availability->totalAlerts,
        );
    }
}
