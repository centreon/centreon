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

namespace App\Monitoring\Infrastructure\Dbal;

use App\Monitoring\Domain\Model\Comment\Comment;
use App\Monitoring\Domain\Model\Comment\CommentId;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceTypeEnum;
use App\Monitoring\Domain\Repository\CommentRepository;
use App\Monitoring\Domain\Repository\Criteria\CommentCriteria;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\SortDirectionEnum;
use App\Shared\Infrastructure\Dbal\DbalCriteriaApplierTrait;
use App\Shared\Infrastructure\Dbal\DbalRepository;
use App\Shared\Infrastructure\InMemory\InMemoryPaginator;
use App\Shared\Infrastructure\TransformerInterface;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reads the comments the broker stores in the real-time database, where the ACL cache (`centreon_acl`) lives too:
 * the access scope is applied in the same query, without crossing databases.
 *
 * A comment is listed while it is active (no deletion time), while the poller holding it still exists, and while
 * its host, and its service for a service comment, are enabled: what the engines no longer monitor is not shown.
 * A deleted poller keeps its row, flagged deleted: its comments are no longer held by any engine, and their engine
 * id, unique only on that poller, could address another comment on any other one.
 *
 * @phpstan-type CommentRowTypeAlias = array{
 *   comment_id: int|string,
 *   internal_id: int|string,
 *   host_id: int|string,
 *   service_id: int|string,
 *   author: string|null,
 *   data: string|null,
 *   entry_time: int|string,
 *   persistent: int|string|null,
 *   entry_type: int|string|null,
 *   poller_id: int|string,
 *   host_name: string,
 *   service_description: string|null,
 *   service_display_name: string|null,
 * }
 */
final readonly class DbalCommentRepository extends DbalRepository implements CommentRepository
{
    use DbalCriteriaApplierTrait;
    private const COLUMNS = [
        'c.comment_id',
        'c.internal_id',
        'c.host_id',
        'c.service_id',
        'c.author',
        'c.data',
        'c.entry_time',
        'c.persistent',
        'c.entry_type',
        // The poller whose engine holds the comment, and gave it its engine id.
        'c.instance_id AS poller_id',
        'h.name AS host_name',
        's.description AS service_description',
        's.display_name AS service_display_name',
    ];

    /**
     * @param TransformerInterface<CommentRowTypeAlias, Comment> $transformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.realtime_connection')]
        private Connection $connection,
        #[Autowire(service: CommentTransformer::class)]
        private TransformerInterface $transformer,
        private AccessScopeResolver $accessScopes,
    ) {
    }

    public function findAll(CommentCriteria $criteria): \IteratorAggregate&\Countable
    {
        $scope = $criteria->accessScope($this->accessScopes->serviceAccessGroups(...), AccessGroupId::class);
        if ($scope->allowsNothing()) {
            return $this->emptyResult($criteria, Comment::class);
        }

        $qb = $this->createActiveCommentsQuery($scope);
        $this->filter($qb, $criteria);

        $mapping = $criteria->getFieldMapping();
        foreach ($criteria->getSort() as $field => $direction) {
            if (isset($mapping[$field])) {
                $qb->addOrderBy($mapping[$field], $direction === SortDirectionEnum::DESC ? 'DESC' : 'ASC');
            }
        }

        // The tie-breaker that keeps pages deterministic.
        $qb->addOrderBy('c.comment_id', 'DESC');

        $pagination = $criteria->getPagination();
        if (! $pagination instanceof Pagination) {
            return $this->fetchComments($qb);
        }

        $this->applyPagination($qb, $pagination);
        $count = $this->countMatching($qb, 'COUNT(*)');

        return new InMemoryPaginator(
            items: $this->fetchComments($qb),
            totalItems: $count,
            currentPage: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );
    }

    public function findOne(CommentId $id, ActingUser $actor): ?Comment
    {
        $scope = $this->accessScopes->serviceAccessGroups($actor);
        if ($scope->allowsNothing()) {
            return null;
        }

        $qb = $this->createActiveCommentsQuery($scope);
        $qb->andWhere($qb->expr()->eq('c.comment_id', $qb->createNamedParameter($id->value, ParameterType::INTEGER)));

        /** @var CommentRowTypeAlias|false $row */
        $row = $qb->executeQuery()->fetchAssociative();

        return $row === false ? null : $this->transformer->transform($row);
    }

    /**
     * The active comments still held by a poller, on enabled resources the scope allows.
     *
     * The scope is checked with two EXISTS on `centreon_acl`, one per kind of comment, rather than one EXISTS
     * whose service condition would be an OR: each of them then reads the (host_id, service_id, group_id) index
     * by its full prefix. A host is granted by its row without a service.
     *
     * @param AccessScope<AccessGroupId> $scope
     */
    private function createActiveCommentsQuery(AccessScope $scope): QueryBuilder
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select(...self::COLUMNS)
            ->from('comments', 'c')
            ->innerJoin('c', 'hosts', 'h', 'h.host_id = c.host_id AND h.enabled = 1')
            ->innerJoin('c', 'instances', 'i', 'i.instance_id = c.instance_id AND i.deleted = 0')
            ->leftJoin('c', 'services', 's', 's.host_id = c.host_id AND s.service_id = c.service_id AND s.enabled = 1')
            ->where('c.deletion_time IS NULL OR c.deletion_time = 0')
            ->andWhere('c.service_id = 0 OR s.service_id IS NOT NULL');

        if (! $scope->isUnrestricted()) {
            $groupIds = $qb->createNamedParameter($scope->allowedIdValues(), ArrayParameterType::INTEGER);
            $qb->andWhere(
                "(c.service_id = 0 AND EXISTS (
                    SELECT 1 FROM centreon_acl acl
                    WHERE acl.host_id = c.host_id AND acl.service_id IS NULL AND acl.group_id IN ({$groupIds})
                ))
                OR (c.service_id <> 0 AND EXISTS (
                    SELECT 1 FROM centreon_acl acl
                    WHERE acl.host_id = c.host_id AND acl.service_id = c.service_id AND acl.group_id IN ({$groupIds})
                ))"
            );
        }

        return $qb;
    }

    private function filter(QueryBuilder $qb, CommentCriteria $criteria): void
    {
        if (($search = $criteria->getSearch()) !== null) {
            $pattern = $qb->createNamedParameter($this->containing($search));
            $qb->andWhere($qb->expr()->or(
                $qb->expr()->like('h.name', $pattern),
                $qb->expr()->like('s.display_name', $pattern),
                $qb->expr()->like('c.author', $pattern),
                $qb->expr()->like('c.data', $pattern),
            ));
        }

        $likes = [
            'h.name' => $criteria->getHostName(),
            's.display_name' => $criteria->getServiceName(),
            'c.author' => $criteria->getAuthor(),
            'c.data' => $criteria->getCommentText(),
        ];
        foreach ($likes as $column => $value) {
            if ($value !== null) {
                $qb->andWhere($qb->expr()->like($column, $qb->createNamedParameter($this->containing($value))));
            }
        }

        $resourceType = $criteria->getResourceType();
        if ($resourceType instanceof MonitoredResourceTypeEnum) {
            $qb->andWhere($resourceType === MonitoredResourceTypeEnum::Host ? 'c.service_id = 0' : 'c.service_id <> 0');
        }

        // As the transformer reads it: only a flag of 1 is persistent, an unset one is not.
        if (($persistent = $criteria->getPersistent()) !== null) {
            $qb->andWhere($persistent ? 'c.persistent = 1' : '(c.persistent IS NULL OR c.persistent <> 1)');
        }
    }

    /**
     * A LIKE pattern matching values that contain $value, its wildcards and escape character taken literally.
     */
    private function containing(string $value): string
    {
        return '%' . addcslashes($value, '%_\\') . '%';
    }

    /**
     * @return Collection<Comment>
     */
    private function fetchComments(QueryBuilder $qb): Collection
    {
        /** @var list<CommentRowTypeAlias> $rows */
        $rows = $qb->executeQuery()->fetchAllAssociative();

        return new Collection(
            array_map(fn (array $row): Comment => $this->transformer->transform($row), $rows),
            Comment::class,
        );
    }
}
