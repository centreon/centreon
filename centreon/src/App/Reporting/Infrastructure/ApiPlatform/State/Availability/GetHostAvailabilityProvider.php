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
use App\Reporting\Domain\Model\Availability\ResourceTypeEnum;
use App\Reporting\Infrastructure\ApiPlatform\Resource\Availability\HostAvailabilityResource;
use App\Reporting\Infrastructure\ApiPlatform\Resource\Availability\MembersAvailabilityOutput;
use App\Reporting\Infrastructure\ApiPlatform\Resource\Availability\ReportingPeriodOutput;
use App\Reporting\Infrastructure\ApiPlatform\Resource\Availability\StatusAvailabilityOutput;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @implements ProviderInterface<HostAvailabilityResource>
 */
final readonly class GetHostAvailabilityProvider implements ProviderInterface
{
    /**
     * @param TransformerInterface<Availability, list<StatusAvailabilityOutput>> $statusesTransformer
     * @param TransformerInterface<ReportingRequest, ReportingPeriodOutput> $periodTransformer
     */
    public function __construct(
        private ReportingRequestResolver $requestResolver,
        private AvailabilityReports $reports,
        #[Autowire(service: StatusAvailabilityOutputTransformer::class)]
        private TransformerInterface $statusesTransformer,
        #[Autowire(service: ReportingPeriodOutputTransformer::class)]
        private TransformerInterface $periodTransformer,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): HostAvailabilityResource
    {
        $request = $this->requestResolver->resolve($context);
        $host = $this->reports->getHost(UriVariables::id($uriVariables, 'hostId'), $request);
        $availability = $this->reports->ofHost($host, $request);
        $services = $this->reports->servicesOfHost($host, $request);
        $averageService = $this->reports->averageOf(ResourceTypeEnum::Service, $services, $request);

        return new HostAvailabilityResource(
            id: $host->id->value,
            name: $host->name,
            period: $this->periodTransformer->transform($request),
            statuses: $this->statusesTransformer->transform($availability),
            totalAlerts: $availability->totalAlerts,
            services: new MembersAvailabilityOutput(
                count: \count($services),
                statuses: $this->statusesTransformer->transform($averageService),
                totalAlerts: $averageService->totalAlerts,
            ),
        );
    }
}
