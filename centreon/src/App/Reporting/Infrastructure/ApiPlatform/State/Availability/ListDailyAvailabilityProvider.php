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
use App\Reporting\Domain\Model\Availability\DailyArchive;
use App\Reporting\Domain\Repository\HostAvailabilityRepository;
use App\Reporting\Domain\Repository\HostGroupAvailabilityRepository;
use App\Reporting\Domain\Repository\ServiceAvailabilityRepository;
use App\Reporting\Domain\Repository\ServiceGroupAvailabilityRepository;
use App\Reporting\Infrastructure\ApiPlatform\Resource\Availability\DailyAvailabilityOutput;
use App\Shared\Domain\Collection;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The days of a host, a service, a host group or a service group, as the path names it.
 *
 * @phpstan-import-type DayToTransformTypeAlias from DailyAvailabilityOutputTransformer
 *
 * @implements ProviderInterface<DailyAvailabilityOutput>
 */
final readonly class ListDailyAvailabilityProvider implements ProviderInterface
{
    /**
     * @param TransformerInterface<DayToTransformTypeAlias, DailyAvailabilityOutput> $transformer
     */
    public function __construct(
        private ReportingRequestResolver $requestResolver,
        private AvailabilityReports $reports,
        private HostAvailabilityRepository $hosts,
        private ServiceAvailabilityRepository $services,
        private HostGroupAvailabilityRepository $hostGroups,
        private ServiceGroupAvailabilityRepository $serviceGroups,
        #[Autowire(service: DailyAvailabilityOutputTransformer::class)]
        private TransformerInterface $transformer,
    ) {
    }

    /**
     * @return list<DailyAvailabilityOutput>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $request = $this->requestResolver->resolve($context);
        $timezone = $request->period->timezone();

        return array_values(array_map(
            fn (DailyArchive $day): DailyAvailabilityOutput => $this->transformer->transform(['day' => $day, 'timezone' => $timezone]),
            $this->days($uriVariables, $request)->toArray(),
        ));
    }

    /**
     * @param array<string, mixed> $uriVariables
     *
     * @return Collection<DailyArchive>
     */
    private function days(array $uriVariables, ReportingRequest $request): Collection
    {
        if (isset($uriVariables['hostGroupId'])) {
            $hostGroup = $this->reports->getHostGroup(UriVariables::id($uriVariables, 'hostGroupId'), $request);

            return $this->hostGroups->findDailyArchives($hostGroup->id, $request->actor, $request->window);
        }

        if (isset($uriVariables['serviceGroupId'])) {
            $serviceGroup = $this->reports->getServiceGroup(UriVariables::id($uriVariables, 'serviceGroupId'), $request);

            return $this->serviceGroups->findDailyArchives($serviceGroup->id, $request->actor, $request->window);
        }

        if (isset($uriVariables['serviceId'])) {
            $service = $this->reports->getService(
                UriVariables::id($uriVariables, 'hostId'),
                UriVariables::id($uriVariables, 'serviceId'),
                $request,
            );

            return $this->services->findDailyArchives($service->host->id, $service->id, $request->window);
        }

        $host = $this->reports->getHost(UriVariables::id($uriVariables, 'hostId'), $request);

        return $this->hosts->findDailyArchives($host->id, $request->window);
    }
}
