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

namespace App\Monitoring\Infrastructure\ApiPlatform\State\Downtime;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\Monitoring\Domain\Model\Resource\MonitoredGroup;
use App\Monitoring\Domain\Repository\Criteria\MonitoredResourceCriteria;
use App\Monitoring\Domain\Repository\MonitoredGroupRepository;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Downtime\DowntimeGroupChoiceOutput;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\Paginator;
use App\Shared\Infrastructure\ApiPlatform\State\FilterAwareProviderTrait;
use App\Shared\Infrastructure\ApiPlatform\State\PaginationResolver;
use App\Shared\Infrastructure\ApiPlatform\State\SortAwareProviderTrait;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Webmozart\Assert\Assert;

/**
 * The host groups, service groups or pollers the downtime form offers, as the operation's `group_type` extra
 * property tells: those the user may see, holding at least one resource the user may see.
 *
 * @implements ProviderInterface<DowntimeGroupChoiceOutput>
 */
final readonly class ListDowntimeGroupChoicesProvider implements ProviderInterface
{
    use FilterAwareProviderTrait;
    use SortAwareProviderTrait;
    public const GROUP_TYPE = 'group_type';
    public const HOST_GROUPS = 'host_groups';
    public const SERVICE_GROUPS = 'service_groups';
    public const POLLERS = 'pollers';

    /**
     * @param TransformerInterface<MonitoredGroup, DowntimeGroupChoiceOutput> $transformer
     */
    public function __construct(
        #[Autowire(service: DowntimeGroupChoiceTransformer::class)]
        private TransformerInterface $transformer,
        private MonitoredGroupRepository $repository,
        private PaginationResolver $paginationResolver,
        private Security $security,
    ) {
    }

    /**
     * @return iterable<DowntimeGroupChoiceOutput>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): iterable
    {
        $credentialUser = $this->security->getUser();
        Assert::isInstanceOf($credentialUser, CredentialUser::class);

        $criteria = MonitoredResourceCriteria::forActor($credentialUser->credential->actingUser());
        if (($pagination = $this->paginationResolver->resolve($operation, $context)) instanceof Pagination) {
            $criteria = $criteria->withPagination($pagination);
        }

        /** @var array<string, mixed> $filters */
        $filters = $context['filters'] ?? [];
        if (($name = $this->handleLikeFilter($filters['name'] ?? null, 'name')) !== null) {
            $criteria = $criteria->withName($name);
        }

        $criteria = $this->handleSort($filters, $criteria);

        $groups = match ($operation->getExtraProperties()[self::GROUP_TYPE] ?? null) {
            self::HOST_GROUPS => $this->repository->findHostGroups($criteria),
            self::SERVICE_GROUPS => $this->repository->findServiceGroups($criteria),
            self::POLLERS => $this->repository->findPollers($criteria),
            default => throw new \LogicException(sprintf('The operation %s does not tell which groups to list.', (string) $operation->getName())),
        };

        $outputs = [];
        foreach ($groups as $group) {
            $outputs[] = $this->transformer->transform($group);
        }

        if (! $groups instanceof Paginator) {
            return $outputs;
        }

        return new TraversablePaginator(
            new \ArrayIterator($outputs),
            $groups->getCurrentPage(),
            $groups->getItemsPerPage(),
            $groups->getTotalItems(),
        );
    }
}
