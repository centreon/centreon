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
use App\Monitoring\Domain\Model\Downtime\DowntimeStatusEnum;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceTypeEnum;
use App\Monitoring\Domain\Repository\Criteria\DowntimeCriteria;
use App\Monitoring\Domain\Repository\DowntimeRepository;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Downtime\DowntimeResource;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\Paginator;
use App\Shared\Domain\Repository\SortDirectionEnum;
use App\Shared\Infrastructure\ApiPlatform\State\FilterAwareProviderTrait;
use App\Shared\Infrastructure\ApiPlatform\State\PaginationResolver;
use App\Shared\Infrastructure\ApiPlatform\State\SortAwareProviderTrait;
use App\Shared\Infrastructure\TransformerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Webmozart\Assert\Assert;

/**
 * Without a status filter, only the downtimes that still matter are listed, scheduled or in progress: the history
 * of the finished and cancelled ones is large.
 *
 * @implements ProviderInterface<DowntimeResource>
 */
final readonly class ListDowntimesProvider implements ProviderInterface
{
    use FilterAwareProviderTrait;
    use SortAwareProviderTrait;

    /**
     * @param TransformerInterface<DowntimeAt, DowntimeResource> $transformer
     */
    public function __construct(
        #[Autowire(service: DowntimeResourceTransformer::class)]
        private TransformerInterface $transformer,
        private DowntimeRepository $repository,
        private PaginationResolver $paginationResolver,
        private Security $security,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return iterable<DowntimeResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): iterable
    {
        $credentialUser = $this->security->getUser();
        Assert::isInstanceOf($credentialUser, CredentialUser::class);

        // One time for the whole response: the filter and every status shown agree.
        $now = $this->clock->now();
        $criteria = DowntimeCriteria::forActor($credentialUser->credential->actingUser());
        if (($pagination = $this->paginationResolver->resolve($operation, $context)) instanceof Pagination) {
            $criteria = $criteria->withPagination($pagination);
        }

        /** @var array<string, mixed> $filters */
        $filters = $context['filters'] ?? [];
        $criteria = $this->filter($criteria, $filters, $now);

        $criteria = $this->handleSort($filters, $criteria);
        if ($criteria->getSort() === []) {
            $criteria = $criteria->withSort('start_time', SortDirectionEnum::DESC);
        }

        $downtimes = $this->repository->findAll($criteria);
        $resources = [];
        foreach ($downtimes as $downtime) {
            $resources[] = $this->transformer->transform(new DowntimeAt($downtime, $now));
        }

        if (! $downtimes instanceof Paginator) {
            return $resources;
        }

        return new TraversablePaginator(
            new \ArrayIterator($resources),
            $downtimes->getCurrentPage(),
            $downtimes->getItemsPerPage(),
            $downtimes->getTotalItems(),
        );
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function filter(DowntimeCriteria $criteria, array $filters, \DateTimeImmutable $now): DowntimeCriteria
    {
        if (($search = $this->handleSearchFilter($filters['search'] ?? null)) !== null) {
            $criteria = $criteria->withSearch($search);
        }

        if (($hostName = $this->handleLikeFilter($filters['host_name'] ?? null, 'host_name')) !== null) {
            $criteria = $criteria->withHostName($hostName);
        }

        if (($serviceName = $this->handleLikeFilter($filters['service_name'] ?? null, 'service_name')) !== null) {
            $criteria = $criteria->withServiceName($serviceName);
        }

        if (($author = $this->handleLikeFilter($filters['author'] ?? null, 'author')) !== null) {
            $criteria = $criteria->withAuthor($author);
        }

        if (($comment = $this->handleLikeFilter($filters['comment'] ?? null, 'comment')) !== null) {
            $criteria = $criteria->withComment($comment);
        }

        if (($type = $filters['type'] ?? null) !== null && $type !== '') {
            $resourceType = is_string($type) ? MonitoredResourceTypeEnum::tryFrom($type) : null;
            if ($resourceType === null) {
                throw new BadRequestHttpException('The "type" filter must be "host" or "service".');
            }

            $criteria = $criteria->withResourceType($resourceType);
        }

        $criteria = $criteria->withStatuses($this->statuses($filters['status'] ?? null), $now);

        if (($recurrent = $this->handleBoolFilter($filters['recurrent'] ?? null, 'recurrent')) !== null) {
            return $criteria->withRecurrent($recurrent);
        }

        return $criteria;
    }

    /**
     * @return non-empty-list<DowntimeStatusEnum>
     */
    private function statuses(mixed $filter): array
    {
        if ($filter === null || $filter === '') {
            return [DowntimeStatusEnum::Scheduled, DowntimeStatusEnum::InProgress];
        }

        $statuses = [];
        foreach (is_string($filter) ? explode(',', $filter) : [null] as $value) {
            $status = $value !== null ? DowntimeStatusEnum::tryFrom(trim($value)) : null;
            if ($status === null) {
                throw new BadRequestHttpException(sprintf(
                    'The "status" filter takes a comma-separated list of: %s.',
                    implode(', ', array_map(static fn (DowntimeStatusEnum $status): string => $status->value, DowntimeStatusEnum::cases())),
                ));
            }

            $statuses[] = $status;
        }

        return $statuses;
    }
}
