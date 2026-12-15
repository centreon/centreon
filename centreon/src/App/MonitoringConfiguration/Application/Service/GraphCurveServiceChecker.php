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

use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Aggregate\Service\Service;
use App\MonitoringConfiguration\Domain\Exception\GraphCurveServiceNotFoundException;
use App\MonitoringConfiguration\Domain\Repository\ServiceRepository;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Collection;

/**
 * Re-checks the service a curve is restricted to: a regular service directly linked to that regular host, that the
 * actor can see. An inaccessible service is reported as nonexistent.
 */
final readonly class GraphCurveServiceChecker
{
    public function __construct(
        private ServiceRepository $serviceRepository,
    ) {
    }

    /**
     * @throws GraphCurveServiceNotFoundException
     */
    public function assertAccessible(HostServicePair $service, ActingUser $actor): void
    {
        $isOnHost = $this->serviceRepository->findOneOnHost($service->serviceId, $service->hostId) instanceof Service;
        if (! $isOnHost || count($this->serviceRepository->findVisiblePairs(new Collection([$service], HostServicePair::class), $actor)) === 0) {
            throw new GraphCurveServiceNotFoundException($service->hostId->value, $service->serviceId->value);
        }
    }
}
