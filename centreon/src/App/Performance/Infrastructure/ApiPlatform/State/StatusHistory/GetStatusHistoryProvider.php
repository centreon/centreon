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

namespace App\Performance\Infrastructure\ApiPlatform\State\StatusHistory;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use ApiPlatform\Validator\ValidatorInterface;
use App\Performance\Domain\Model\GraphService;
use App\Performance\Domain\Model\StatusHistory;
use App\Performance\Domain\Model\StatusSegment;
use App\Performance\Domain\Repository\Criteria\MetricCatalogCriteria;
use App\Performance\Domain\Repository\MetricCatalogRepository;
use App\Performance\Domain\Repository\StatusHistoryReader;
use App\Performance\Infrastructure\ApiPlatform\Resource\StatusHistory\ServiceStatusHistoryOutput;
use App\Performance\Infrastructure\ApiPlatform\Resource\StatusHistory\StatusHistoryResource;
use App\Performance\Infrastructure\ApiPlatform\Resource\StatusHistory\StatusSegmentOutput;
use App\Performance\Infrastructure\ApiPlatform\State\QueryTimeWindow;
use App\Security\Infrastructure\Security\CredentialUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Webmozart\Assert\Assert;

/**
 * Reads the status history of services only after looking every one of them up again among those the user may
 * see: an id is never trusted, and an id the user may not see is reported in the same words as one that does
 * not exist.
 *
 * @implements ProviderInterface<StatusHistoryResource>
 */
final readonly class GetStatusHistoryProvider implements ProviderInterface
{
    public function __construct(
        private MetricCatalogRepository $catalog,
        private StatusHistoryReader $reader,
        private ValidatorInterface $validator,
        private Security $security,
        private RequestStack $requestStack,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): StatusHistoryResource
    {
        $request = $context['request'] ?? $this->requestStack->getCurrentRequest();
        Assert::isInstanceOf($request, Request::class);
        $parameters = $request->query->all();

        $query = new StatusHistoryQuery(
            performanceServiceId: $this->listOrValue($parameters['performance_service_id'] ?? null),
            start: $parameters['start'] ?? null,
            end: $parameters['end'] ?? null,
        );
        $this->validator->validate($query);

        // Guaranteed by the constraints of the query.
        Assert::isList($query->performanceServiceId);
        Assert::allString($query->performanceServiceId);
        Assert::string($query->start);
        Assert::string($query->end);

        $window = QueryTimeWindow::fromQuery($query->start, $query->end);
        $serviceIds = array_values(array_unique(array_map(intval(...), $query->performanceServiceId)));
        Assert::notEmpty($serviceIds);

        $credentialUser = $this->security->getUser();
        Assert::isInstanceOf($credentialUser, CredentialUser::class);
        $criteria = MetricCatalogCriteria::forActor($credentialUser->credential->actingUser())->withServiceIds($serviceIds);

        /** @var array<int, GraphService> $visible */
        $visible = [];
        foreach ($this->catalog->findServices($criteria) as $service) {
            $visible[$service->id] = $service;
        }

        $missing = array_values(array_diff($serviceIds, array_keys($visible)));
        if ($missing !== []) {
            throw QueryTimeWindow::invalid('performanceServiceId', sprintf('Services not found: %s.', implode(', ', $missing)));
        }

        $services = array_map(static fn (int $id): GraphService => $visible[$id], $serviceIds);
        Assert::notEmpty($services);

        return new StatusHistoryResource(array_map(
            static fn (StatusHistory $history): ServiceStatusHistoryOutput => new ServiceStatusHistoryOutput(
                performanceServiceId: $history->service->id,
                hostName: $history->service->hostName,
                serviceName: $history->service->name,
                segments: array_map(
                    static fn (StatusSegment $segment): StatusSegmentOutput => new StatusSegmentOutput(
                        status: $segment->status->label(),
                        start: $segment->start->format(\DateTimeInterface::ATOM),
                        end: $segment->end->format(\DateTimeInterface::ATOM),
                    ),
                    $history->segments,
                ),
            ),
            $this->reader->read($services, $window),
        ));
    }

    /**
     * "x[3]=1" arrives as an array with keys of its own: only its values matter, so a keyed list counts as a list.
     */
    private function listOrValue(mixed $value): mixed
    {
        return is_array($value) ? array_values($value) : $value;
    }
}
