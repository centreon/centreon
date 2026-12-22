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
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\Reporting\Domain\Model\Availability\Availability;
use App\Reporting\Domain\Model\Availability\ResourceTypeEnum;
use App\Reporting\Domain\Model\Availability\ServiceArchive;
use App\Reporting\Domain\Repository\ServiceAvailabilityRepository;
use App\Reporting\Infrastructure\ApiPlatform\Resource\Availability\ServiceAvailabilityRowOutput;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @phpstan-import-type ServiceRowToTransformTypeAlias from ServiceAvailabilityRowOutputTransformer
 *
 * @implements ProviderInterface<ServiceAvailabilityRowOutput>
 */
final readonly class ListHostServicesAvailabilityProvider implements ProviderInterface
{
    use MemberPageTrait;

    /**
     * @param TransformerInterface<ServiceRowToTransformTypeAlias, ServiceAvailabilityRowOutput> $rowTransformer
     */
    public function __construct(
        private ReportingRequestResolver $requestResolver,
        private MemberCriteriaResolver $criteriaResolver,
        private AvailabilityReports $reports,
        private ServiceAvailabilityRepository $repository,
        #[Autowire(service: ServiceAvailabilityRowOutputTransformer::class)]
        private TransformerInterface $rowTransformer,
    ) {
    }

    /**
     * @return list<ServiceAvailabilityRowOutput>|TraversablePaginator<ServiceAvailabilityRowOutput>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array|TraversablePaginator
    {
        $request = $this->requestResolver->resolve($context);
        $host = $this->reports->getHost(UriVariables::id($uriVariables, 'hostId'), $request);
        $criteria = $this->criteriaResolver->resolve($this->reports->memberCriteria(ResourceTypeEnum::Service, $request), $operation, $context);

        return $this->pageOf(
            $this->repository->findHostServices($host->id, $criteria),
            fn (ServiceArchive $member): ServiceAvailabilityRowOutput => $this->rowTransformer->transform([
                'member' => $member,
                'availability' => Availability::overPeriod($member->archive, $request->duration),
            ]),
        );
    }
}
