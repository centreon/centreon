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
use App\Reporting\Domain\Model\Availability\HostArchive;
use App\Reporting\Domain\Model\Availability\ResourceTypeEnum;
use App\Reporting\Domain\Model\Availability\ServiceArchive;
use App\Reporting\Domain\Repository\HostAvailabilityRepository;
use App\Reporting\Domain\Repository\HostGroupAvailabilityRepository;
use App\Reporting\Domain\Repository\ServiceAvailabilityRepository;
use App\Reporting\Domain\Repository\ServiceGroupAvailabilityRepository;
use App\Shared\Domain\Collection;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * A report of a host, a service, a host group or a service group, as the path names it, as a CSV file.
 *
 * @implements ProviderInterface<object>
 */
final readonly class ExportAvailabilityProvider implements ProviderInterface
{
    public function __construct(
        private ReportingRequestResolver $requestResolver,
        private AvailabilityReports $reports,
        private HostAvailabilityRepository $hosts,
        private ServiceAvailabilityRepository $services,
        private HostGroupAvailabilityRepository $hostGroups,
        private ServiceGroupAvailabilityRepository $serviceGroups,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): Response
    {
        $request = $this->requestResolver->resolve($context);
        $timezone = $request->period->timezone();

        if (isset($uriVariables['hostGroupId'])) {
            $hostGroup = $this->reports->getHostGroup(UriVariables::id($uriVariables, 'hostGroupId'), $request);
            $hosts = $this->reports->hostsOfHostGroup($hostGroup, $request);
            $csv = (new AvailabilityCsv(['Host group'], [$hostGroup->name], $request))
                ->addAvailability(Availability::ofAverageMember($this->reports->averageHostOfHostGroup($hostGroup, $request), $request->duration))
                ->addMembers(ResourceTypeEnum::Host, ['Host'], $this->hostRows($hosts, $request))
                ->addDays(ResourceTypeEnum::Host, $this->hostGroups->findDailyArchives($hostGroup->id, $request->actor, $request->window), $timezone);

            return $this->response($csv, ['host-group', $hostGroup->name], $request);
        }

        if (isset($uriVariables['serviceGroupId'])) {
            $serviceGroup = $this->reports->getServiceGroup(UriVariables::id($uriVariables, 'serviceGroupId'), $request);
            $services = $this->reports->servicesOfServiceGroup($serviceGroup, $request);
            $csv = (new AvailabilityCsv(['Service group'], [$serviceGroup->name], $request))
                ->addAvailability(Availability::ofAverageMember($this->reports->averageServiceOfServiceGroup($serviceGroup, $request), $request->duration))
                ->addMembers(ResourceTypeEnum::Service, ['Host', 'Service'], $this->serviceRows($services, $request))
                ->addDays(ResourceTypeEnum::Service, $this->serviceGroups->findDailyArchives($serviceGroup->id, $request->actor, $request->window), $timezone);

            return $this->response($csv, ['service-group', $serviceGroup->name], $request);
        }

        if (isset($uriVariables['serviceId'])) {
            $service = $this->reports->getService(
                UriVariables::id($uriVariables, 'hostId'),
                UriVariables::id($uriVariables, 'serviceId'),
                $request,
            );
            $csv = (new AvailabilityCsv(['Host', 'Service'], [$service->host->name, $service->name], $request))
                ->addAvailability($this->reports->ofService($service, $request))
                ->addDays(ResourceTypeEnum::Service, $this->services->findDailyArchives($service->host->id, $service->id, $request->window), $timezone);

            return $this->response($csv, ['service', $service->host->name, $service->name], $request);
        }

        $host = $this->reports->getHost(UriVariables::id($uriVariables, 'hostId'), $request);
        $services = $this->reports->servicesOfHost($host, $request);
        $csv = (new AvailabilityCsv(['Host'], [$host->name], $request))
            ->addAvailability($this->reports->ofHost($host, $request))
            ->addMembers(ResourceTypeEnum::Service, ['Service'], $this->serviceRows($services, $request, withHost: false))
            ->addDays(ResourceTypeEnum::Host, $this->hosts->findDailyArchives($host->id, $request->window), $timezone);

        return $this->response($csv, ['host', $host->name], $request);
    }

    /**
     * @param Collection<HostArchive> $hosts
     *
     * @return list<array{names: list<string>, availability: Availability}>
     */
    private function hostRows(Collection $hosts, ReportingRequest $request): array
    {
        $availabilities = $this->reports->ofMembers($hosts, $request)->toArray();

        return array_values(array_map(
            static fn (HostArchive $host, Availability $availability): array => ['names' => [$host->host->name], 'availability' => $availability],
            $hosts->toArray(),
            $availabilities,
        ));
    }

    /**
     * @param Collection<ServiceArchive> $services
     *
     * @return list<array{names: list<string>, availability: Availability}>
     */
    private function serviceRows(Collection $services, ReportingRequest $request, bool $withHost = true): array
    {
        $availabilities = $this->reports->ofMembers($services, $request)->toArray();

        return array_values(array_map(
            static fn (ServiceArchive $service, Availability $availability): array => [
                'names' => $withHost ? [$service->service->host->name, $service->service->name] : [$service->service->name],
                'availability' => $availability,
            ],
            $services->toArray(),
            $availabilities,
        ));
    }

    /**
     * @param list<string> $nameParts
     */
    private function response(AvailabilityCsv $csv, array $nameParts, ReportingRequest $request): Response
    {
        $period = $request->period;
        $name = implode('-', [
            'availability',
            ...$nameParts,
            $period->start->format('Y-m-d'),
            $period->end->modify('-1 day')->format('Y-m-d'),
        ]);
        $fileName = preg_replace('/[\x00-\x1f\x7f"\/\\\\]/u', '_', $name) . '.csv';
        $fallbackName = (string) preg_replace('/[^A-Za-z0-9._-]/', '_', $fileName);

        return new Response($csv->toString(), Response::HTTP_OK, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $fileName, $fallbackName),
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
