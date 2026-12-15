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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphCurve;

use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurve;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Repository\HostRepository;
use App\MonitoringConfiguration\Domain\Repository\ServiceRepository;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphCurve\GraphCurveResource;
use App\Shared\Domain\Collection;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Names the services of the curves as stored, in two queries whatever the number of curves. Curves are global
 * objects: the names are not scoped by ACL, as legacy.
 */
final readonly class GraphCurveResourceBuilder
{
    /**
     * @param TransformerInterface<GraphCurveView, GraphCurveResource> $transformer
     */
    public function __construct(
        #[Autowire(service: GraphCurveResourceTransformer::class)]
        private TransformerInterface $transformer,
        private HostRepository $hostRepository,
        private ServiceRepository $serviceRepository,
    ) {
    }

    public function build(GraphCurve $curve): GraphCurveResource
    {
        return $this->buildAll([$curve])[0];
    }

    /**
     * @param iterable<GraphCurve> $curves
     *
     * @return list<GraphCurveResource> in the order of the curves
     */
    public function buildAll(iterable $curves): array
    {
        $hostIds = [];
        $serviceIds = [];
        $curveList = [];
        foreach ($curves as $curve) {
            $curveList[] = $curve;
            if ($curve->service instanceof HostServicePair) {
                $hostIds[$curve->service->hostId->value] = $curve->service->hostId;
                $serviceIds[$curve->service->serviceId->value] = $curve->service->serviceId;
            }
        }

        $hostNames = $hostIds === [] ? [] : $this->hostRepository->findStoredNamesByIds(new Collection(array_values($hostIds), HostId::class));
        $serviceNames = $serviceIds === [] ? [] : $this->serviceRepository->findStoredNamesByIds(new Collection(array_values($serviceIds), ServiceId::class));

        return array_map(
            fn (GraphCurve $curve): GraphCurveResource => $this->transformer->transform(new GraphCurveView(
                curve: $curve,
                hostName: $curve->service instanceof HostServicePair ? $hostNames[$curve->service->hostId->value] ?? null : null,
                serviceName: $curve->service instanceof HostServicePair ? $serviceNames[$curve->service->serviceId->value] ?? null : null,
            )),
            $curveList,
        );
    }
}
