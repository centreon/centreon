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
use App\Reporting\Domain\Model\Availability\HostArchive;
use App\Reporting\Domain\Model\Availability\ResourceTypeEnum;
use App\Reporting\Domain\Repository\HostGroupAvailabilityRepository;
use App\Reporting\Infrastructure\ApiPlatform\Resource\Availability\HostAvailabilityRowOutput;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @phpstan-import-type HostRowToTransformTypeAlias from HostAvailabilityRowOutputTransformer
 *
 * @implements ProviderInterface<HostAvailabilityRowOutput>
 */
final readonly class ListHostGroupHostsAvailabilityProvider implements ProviderInterface
{
    use MemberPageTrait;

    /**
     * @param TransformerInterface<HostRowToTransformTypeAlias, HostAvailabilityRowOutput> $rowTransformer
     */
    public function __construct(
        private ReportingRequestResolver $requestResolver,
        private MemberCriteriaResolver $criteriaResolver,
        private AvailabilityReports $reports,
        private HostGroupAvailabilityRepository $repository,
        #[Autowire(service: HostAvailabilityRowOutputTransformer::class)]
        private TransformerInterface $rowTransformer,
    ) {
    }

    /**
     * @return list<HostAvailabilityRowOutput>|TraversablePaginator<HostAvailabilityRowOutput>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array|TraversablePaginator
    {
        $request = $this->requestResolver->resolve($context);
        $hostGroup = $this->reports->getHostGroup(UriVariables::id($uriVariables, 'hostGroupId'), $request);
        $criteria = $this->criteriaResolver->resolve($this->reports->memberCriteria(ResourceTypeEnum::Host, $request), $operation, $context);

        return $this->pageOf(
            $this->repository->findMembers($hostGroup->id, $criteria),
            fn (HostArchive $member): HostAvailabilityRowOutput => $this->rowTransformer->transform([
                'member' => $member,
                'availability' => Availability::overPeriod($member->archive, $request->duration),
            ]),
        );
    }
}
