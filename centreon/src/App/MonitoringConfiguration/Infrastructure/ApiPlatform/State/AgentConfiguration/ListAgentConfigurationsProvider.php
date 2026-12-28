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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\AgentConfiguration;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationTypeEnum;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Model\AgentConfiguration\AgentConfigurationSummary;
use App\MonitoringConfiguration\Domain\Repository\AgentConfigurationRepository;
use App\MonitoringConfiguration\Domain\Repository\Criteria\AgentConfigurationCriteria;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\AgentConfigurationCollectionOutput;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\Paginator;
use App\Shared\Domain\Repository\SortDirectionEnum;
use App\Shared\Infrastructure\ApiPlatform\State\FilterAwareProviderTrait;
use App\Shared\Infrastructure\ApiPlatform\State\PaginationResolver;
use App\Shared\Infrastructure\ApiPlatform\State\SortAwareProviderTrait;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Webmozart\Assert\Assert;

/**
 * @implements ProviderInterface<AgentConfigurationCollectionOutput>
 */
final readonly class ListAgentConfigurationsProvider implements ProviderInterface
{
    use FilterAwareProviderTrait;
    use SortAwareProviderTrait;

    /**
     * @param TransformerInterface<AgentConfigurationSummary, AgentConfigurationCollectionOutput> $transformer
     */
    public function __construct(
        #[Autowire(service: AgentConfigurationCollectionOutputTransformer::class)]
        private TransformerInterface $transformer,
        private AgentConfigurationRepository $repository,
        private PaginationResolver $paginationResolver,
        private Security $security,
    ) {
    }

    /**
     * @return iterable<AgentConfigurationCollectionOutput>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): iterable
    {
        $credentialUser = $this->security->getUser();
        Assert::isInstanceOf($credentialUser, CredentialUser::class);

        $criteria = AgentConfigurationCriteria::forActor($credentialUser->credential->actingUser());
        if (($pagination = $this->paginationResolver->resolve($operation, $context)) instanceof Pagination) {
            $criteria = $criteria->withPagination($pagination);
        }

        /** @var array<string, mixed> $filters */
        $filters = $context['filters'] ?? [];
        if (($name = $this->handleLikeFilter($filters['name'] ?? null, 'name')) !== null) {
            $criteria = $criteria->withName($name);
        }

        $types = array_map($this->toType(...), $this->listFilter($filters['type'] ?? null, 'type'));
        if ($types !== []) {
            $criteria = $criteria->withTypes($types);
        }

        $pollerIds = array_map($this->toPollerId(...), $this->listFilter($filters['poller_id'] ?? null, 'poller_id'));
        if ($pollerIds !== []) {
            $criteria = $criteria->withPollerIds(new Collection($pollerIds, PollerId::class));
        }

        $criteria = $this->handleSort($filters, $criteria);
        if ($criteria->getSort() === []) {
            $criteria = $criteria->withSort('name', SortDirectionEnum::ASC);
        }

        $summaries = $this->repository->findAll($criteria);
        $resources = [];
        foreach ($summaries as $summary) {
            $resources[] = $this->transformer->transform($summary);
        }

        if (! $summaries instanceof Paginator) {
            return $resources;
        }

        return new TraversablePaginator(
            new \ArrayIterator($resources),
            $summaries->getCurrentPage(),
            $summaries->getItemsPerPage(),
            $summaries->getTotalItems()
        );
    }

    /**
     * @return list<mixed>
     */
    private function listFilter(mixed $value, string $filterName): array
    {
        if ($value === null) {
            return [];
        }

        if (! is_array($value) || ! array_is_list($value)) {
            throw new BadRequestHttpException(sprintf('The "%s" filter must use the "%s[]=value" format.', $filterName, $filterName));
        }

        return $value;
    }

    private function toType(mixed $value): AgentConfigurationTypeEnum
    {
        return (is_string($value) ? AgentConfigurationTypeEnum::tryFrom($value) : null)
            ?? throw new BadRequestHttpException('The "type" filter must hold agent types.');
    }

    private function toPollerId(mixed $value): PollerId
    {
        $id = $this->handlePositiveIntFilter($value, 'poller_id');
        if ($id === null) {
            throw new BadRequestHttpException('The "poller_id" filter must be a positive integer.');
        }

        return new PollerId($id);
    }
}
