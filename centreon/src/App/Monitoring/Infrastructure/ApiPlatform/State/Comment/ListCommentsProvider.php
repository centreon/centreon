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

namespace App\Monitoring\Infrastructure\ApiPlatform\State\Comment;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\Monitoring\Domain\Model\Comment\Comment;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceTypeEnum;
use App\Monitoring\Domain\Repository\CommentRepository;
use App\Monitoring\Domain\Repository\Criteria\CommentCriteria;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Comment\CommentResource;
use App\Security\Infrastructure\Security\CredentialUser;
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
 * @implements ProviderInterface<CommentResource>
 */
final readonly class ListCommentsProvider implements ProviderInterface
{
    use FilterAwareProviderTrait;
    use SortAwareProviderTrait;

    /**
     * @param TransformerInterface<Comment, CommentResource> $transformer
     */
    public function __construct(
        #[Autowire(service: CommentResourceTransformer::class)]
        private TransformerInterface $transformer,
        private CommentRepository $repository,
        private PaginationResolver $paginationResolver,
        private Security $security,
    ) {
    }

    /**
     * @return iterable<CommentResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): iterable
    {
        $credentialUser = $this->security->getUser();
        Assert::isInstanceOf($credentialUser, CredentialUser::class);

        $criteria = CommentCriteria::forActor($credentialUser->credential->actingUser());
        if (($pagination = $this->paginationResolver->resolve($operation, $context)) instanceof Pagination) {
            $criteria = $criteria->withPagination($pagination);
        }

        /** @var array<string, mixed> $filters */
        $filters = $context['filters'] ?? [];
        $criteria = $this->filter($criteria, $filters);

        $criteria = $this->handleSort($filters, $criteria);
        if ($criteria->getSort() === []) {
            $criteria = $criteria->withSort('entry_time', SortDirectionEnum::DESC);
        }

        $comments = $this->repository->findAll($criteria);
        $resources = [];
        foreach ($comments as $comment) {
            $resources[] = $this->transformer->transform($comment);
        }

        if (! $comments instanceof Paginator) {
            return $resources;
        }

        return new TraversablePaginator(
            new \ArrayIterator($resources),
            $comments->getCurrentPage(),
            $comments->getItemsPerPage(),
            $comments->getTotalItems(),
        );
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function filter(CommentCriteria $criteria, array $filters): CommentCriteria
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

        if (($text = $this->handleLikeFilter($filters['text'] ?? null, 'text')) !== null) {
            $criteria = $criteria->withCommentText($text);
        }

        if (($type = $filters['type'] ?? null) !== null && $type !== '') {
            $resourceType = is_string($type) ? MonitoredResourceTypeEnum::tryFrom($type) : null;
            if ($resourceType === null) {
                throw new BadRequestHttpException('The "type" filter must be "host" or "service".');
            }

            $criteria = $criteria->withResourceType($resourceType);
        }

        if (($persistent = $this->handleBoolFilter($filters['persistent'] ?? null, 'persistent')) !== null) {
            return $criteria->withPersistent($persistent);
        }

        return $criteria;
    }
}
