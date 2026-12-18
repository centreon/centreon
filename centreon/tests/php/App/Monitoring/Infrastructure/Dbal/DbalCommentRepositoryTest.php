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

namespace Tests\App\Monitoring\Infrastructure\Dbal;

use App\Monitoring\Domain\Model\Comment\Comment;
use App\Monitoring\Domain\Model\Comment\CommentEntryTypeEnum;
use App\Monitoring\Domain\Model\Comment\CommentId;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceTypeEnum;
use App\Monitoring\Domain\Repository\Criteria\CommentCriteria;
use App\Monitoring\Infrastructure\Dbal\CommentTransformer;
use App\Monitoring\Infrastructure\Dbal\DbalCommentRepository;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\Paginator;
use App\Shared\Domain\Repository\SortDirectionEnum;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\App\Monitoring\Infrastructure\InsertsRealTimeRows;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class DbalCommentRepositoryTest extends KernelTestCase
{
    use InsertsRealTimeRows;
    private const ACCESS_GROUP_ID = 1_000_001;
    private const OTHER_ACCESS_GROUP_ID = 1_000_002;

    private DbalCommentRepository $repository;

    private FakeResourceAccessRepository $resourceAccess;

    private int $pollerId;

    /** every host is named after it, and every listing filters on it: rows other tests leave never show up */
    private string $tag;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $this->realTimeConnection = $connection;

        $this->resourceAccess = new FakeResourceAccessRepository();
        $this->resourceAccess->activeAccessGroupIds = new Collection([new AccessGroupId(self::ACCESS_GROUP_ID)], AccessGroupId::class);

        $this->repository = new DbalCommentRepository($connection, new CommentTransformer(), new AccessScopeResolver($this->resourceAccess));

        $this->pollerId = $this->insertPoller();
        $this->tag = 'cmt' . bin2hex(random_bytes(4));
    }

    public function testFindOneReadsAnActiveServiceComment(): void
    {
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $serviceId = $this->insertService($hostId, 'meta_3', displayName: 'Total traffic');
        $commentId = $this->insertComment($hostId, $serviceId, [
            'internal_id' => 81,
            'author' => 'jdoe',
            'data' => 'Disk replaced',
            'entry_time' => 1_700_000_123,
            'persistent' => 0,
            'entry_type' => 4,
            'instance_id' => $this->pollerId,
        ]);

        $comment = $this->repository->findOne(new CommentId($commentId), TestActingUsers::unrestricted());

        self::assertInstanceOf(Comment::class, $comment);
        self::assertSame($commentId, $comment->id()->value);
        self::assertSame(81, $comment->internalId);
        self::assertEquals(new MonitoredResourceId($hostId, $serviceId), $comment->resource->id);
        self::assertSame("{$this->tag}-web", $comment->resource->hostName);
        self::assertSame('meta_3', $comment->resource->serviceDescription);
        self::assertSame('Total traffic', $comment->resource->serviceDisplayName);
        self::assertSame($this->pollerId, $comment->resource->pollerId);
        self::assertSame('jdoe', $comment->author);
        self::assertSame('Disk replaced', $comment->text);
        self::assertSame(1_700_000_123, $comment->entryTime->getTimestamp());
        self::assertFalse($comment->persistent);
        self::assertSame(CommentEntryTypeEnum::Acknowledgement, $comment->entryType);
    }

    public function testAHostCommentIsStoredWithAServiceIdOfZero(): void
    {
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $commentId = $this->insertComment($hostId);

        $comment = $this->repository->findOne(new CommentId($commentId), TestActingUsers::unrestricted());

        self::assertInstanceOf(Comment::class, $comment);
        self::assertTrue($comment->isOnHost());
        self::assertEquals(new MonitoredResourceId($hostId), $comment->resource->id);
    }

    public function testACommentHeldByAnotherPollerThanItsHostsKeepsIt(): void
    {
        $otherPollerId = $this->insertPoller();
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $commentId = $this->insertComment($hostId, columns: ['instance_id' => $otherPollerId]);

        self::assertSame($otherPollerId, $this->repository->findOne(new CommentId($commentId), TestActingUsers::unrestricted())?->resource->pollerId);
    }

    public function testACommentWhosePollerWasDeletedIsNeitherListedNorFound(): void
    {
        // No engine holds it any more: its engine id, unique only on its poller, must not reach another poller.
        $deletedPollerId = $this->insertPoller();
        // a deleted poller keeps its row, flagged deleted
        $this->realTimeConnection->update('instances', ['deleted' => 1], ['instance_id' => $deletedPollerId]);
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $flaggedId = $this->insertComment($hostId, columns: ['instance_id' => $deletedPollerId, 'entry_time' => 1_700_000_003]);
        $clearedId = $this->insertComment($hostId, columns: ['instance_id' => null, 'entry_time' => 1_700_000_002]);
        $heldId = $this->insertComment($hostId, columns: ['entry_time' => 1_700_000_001]);

        self::assertNull($this->repository->findOne(new CommentId($flaggedId), TestActingUsers::unrestricted()));
        self::assertNull($this->repository->findOne(new CommentId($clearedId), TestActingUsers::unrestricted()));
        self::assertSame([$heldId], $this->listedIds(CommentCriteria::forActor(TestActingUsers::unrestricted())));
    }

    /**
     * @return iterable<string, array{int|null, bool}>
     */
    public static function provideDeletionTimes(): iterable
    {
        yield 'no deletion time' => [null, true];

        yield 'a deletion time of zero' => [0, true];

        yield 'a deletion time' => [1_700_000_500, false];
    }

    #[DataProvider('provideDeletionTimes')]
    public function testOnlyActiveCommentsAreRead(?int $deletionTime, bool $expectedActive): void
    {
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $commentId = $this->insertComment($hostId, columns: ['deletion_time' => $deletionTime]);

        self::assertSame($expectedActive, $this->repository->findOne(new CommentId($commentId), TestActingUsers::unrestricted()) instanceof Comment);
        self::assertSame($expectedActive ? [$commentId] : [], $this->listedIds(CommentCriteria::forActor(TestActingUsers::unrestricted())));
    }

    public function testTheCommentsOfWhatIsNoLongerMonitoredAreHidden(): void
    {
        $disabledHostId = $this->insertHost("{$this->tag}-disabled", $this->pollerId, enabled: false);
        $serviceOfDisabledHostId = $this->insertService($disabledHostId, 'ping');
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $disabledServiceId = $this->insertService($hostId, 'disk', enabled: false);
        $hidden = [
            $this->insertComment($disabledHostId),
            $this->insertComment($disabledHostId, $serviceOfDisabledHostId),
            $this->insertComment($hostId, $disabledServiceId),
            // the broker may keep the comment of a service it no longer knows
            $this->insertComment($hostId, random_int(100_000_000, 2_000_000_000)),
        ];
        $visible = $this->insertComment($hostId);

        foreach ($hidden as $commentId) {
            self::assertNull($this->repository->findOne(new CommentId($commentId), TestActingUsers::unrestricted()));
        }
        self::assertSame([$visible], $this->listedIds(CommentCriteria::forActor(TestActingUsers::unrestricted())));
    }

    public function testARestrictedActorReadsTheCommentsOfWhatItsAccessGroupsGrant(): void
    {
        $hostId = $this->insertHost("{$this->tag}-a", $this->pollerId);
        $serviceId = $this->insertService($hostId, 'ping');
        $otherServiceId = $this->insertService($hostId, 'disk');
        $otherHostId = $this->insertHost("{$this->tag}-b", $this->pollerId);
        $hostComment = $this->insertComment($hostId, columns: ['entry_time' => 1_700_000_004]);
        $serviceComment = $this->insertComment($hostId, $serviceId, ['entry_time' => 1_700_000_003]);
        $otherServiceComment = $this->insertComment($hostId, $otherServiceId, ['entry_time' => 1_700_000_002]);
        $otherHostComment = $this->insertComment($otherHostId, columns: ['entry_time' => 1_700_000_001]);

        // the host is granted by its row without a service, one service by its own row
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $hostId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $hostId, $serviceId);
        // what another Access Group grants stays hidden
        $this->grantInAclCache(self::OTHER_ACCESS_GROUP_ID, $hostId, $otherServiceId);
        $this->grantInAclCache(self::OTHER_ACCESS_GROUP_ID, $otherHostId);

        $actor = TestActingUsers::restricted(7);
        self::assertSame([$hostComment, $serviceComment], $this->listedIds(CommentCriteria::forActor($actor)));
        self::assertInstanceOf(Comment::class, $this->repository->findOne(new CommentId($serviceComment), $actor));
        self::assertNull($this->repository->findOne(new CommentId($otherServiceComment), $actor));
        self::assertNull($this->repository->findOne(new CommentId($otherHostComment), $actor));

        self::assertSame(
            [$hostComment, $serviceComment, $otherServiceComment, $otherHostComment],
            $this->listedIds(CommentCriteria::forActor(TestActingUsers::unrestricted())),
        );
    }

    public function testAServiceRowDoesNotGrantTheCommentsOfItsHostNorAHostRowThoseOfItsServices(): void
    {
        $hostId = $this->insertHost("{$this->tag}-a", $this->pollerId);
        $serviceId = $this->insertService($hostId, 'ping');
        $hostComment = $this->insertComment($hostId);
        $serviceComment = $this->insertComment($hostId, $serviceId);
        $otherHostId = $this->insertHost("{$this->tag}-b", $this->pollerId);
        $otherServiceId = $this->insertService($otherHostId, 'ping');
        $otherServiceComment = $this->insertComment($otherHostId, $otherServiceId);

        $this->grantInAclCache(self::ACCESS_GROUP_ID, $hostId, $serviceId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $otherHostId);

        $actor = TestActingUsers::restricted(7);
        self::assertNull($this->repository->findOne(new CommentId($hostComment), $actor));
        self::assertNull($this->repository->findOne(new CommentId($otherServiceComment), $actor));
        self::assertSame([$serviceComment], $this->listedIds(CommentCriteria::forActor($actor)));
    }

    // the search is an OR of several columns: it must stay inside the scope and the activity conditions
    public function testASearchOfARestrictedActorKeepsOnlyTheActiveCommentsOfItsScope(): void
    {
        $hostId = $this->insertHost("{$this->tag}-a", $this->pollerId);
        $serviceId = $this->insertService($hostId, 'ping');
        $disabledHostId = $this->insertHost("{$this->tag}-disabled", $this->pollerId, enabled: false);
        $otherHostId = $this->insertHost("{$this->tag}-b", $this->pollerId);
        $otherServiceId = $this->insertService($otherHostId, 'needle-check');
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $hostId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $hostId, $serviceId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $disabledHostId);

        $hostComment = $this->insertComment($hostId, columns: ['data' => 'a needle in the text', 'entry_time' => 1_700_000_002]);
        $serviceComment = $this->insertComment($hostId, $serviceId, ['author' => 'needle-author', 'entry_time' => 1_700_000_001]);
        // in the scope, but not matching, deleted or on a disabled host
        $this->insertComment($hostId, columns: ['data' => 'nothing to find']);
        $this->insertComment($hostId, columns: ['data' => 'a deleted needle', 'deletion_time' => 1_700_000_100]);
        $this->insertComment($disabledHostId, columns: ['data' => 'a needle on a disabled host']);
        // matching on each searched column, out of the scope
        $this->insertComment($otherHostId, columns: ['data' => 'a needle out of the scope']);
        $this->insertComment($otherHostId, columns: ['author' => 'needle-author']);
        $this->insertComment($otherHostId, $otherServiceId);

        $actor = TestActingUsers::restricted(7);
        self::assertSame([$hostComment, $serviceComment], $this->listedIds(CommentCriteria::forActor($actor)->withSearch('needle')));

        $page = $this->repository->findAll($this->taggedCriteria($actor)->withSearch('needle')->withPagination(new Pagination(1, 10)));
        self::assertInstanceOf(Paginator::class, $page);
        self::assertSame(2, $page->getTotalItems());
    }

    public function testAnActorWithoutAccessGroupReadsNothing(): void
    {
        $hostId = $this->insertHost("{$this->tag}-a", $this->pollerId);
        $commentId = $this->insertComment($hostId);
        $this->grantInAclCache(self::ACCESS_GROUP_ID, $hostId);
        $this->resourceAccess->activeAccessGroupIds = new Collection([], AccessGroupId::class);

        $actor = TestActingUsers::restricted(7);
        self::assertNull($this->repository->findOne(new CommentId($commentId), $actor));
        self::assertSame([], $this->listedIds(CommentCriteria::forActor($actor)));

        $page = $this->repository->findAll($this->taggedCriteria($actor)->withPagination(new Pagination(1, 10)));
        self::assertInstanceOf(Paginator::class, $page);
        self::assertSame(0, $page->getTotalItems());
    }

    /**
     * @return iterable<string, array{\Closure(CommentCriteria, string): CommentCriteria, list<string>}>
     */
    public static function provideFilters(): iterable
    {
        yield 'search in a host name' => [static fn (CommentCriteria $criteria): CommentCriteria => $criteria->withSearch('-db'), ['db host', 'db service']];

        yield 'search in a service name' => [static fn (CommentCriteria $criteria): CommentCriteria => $criteria->withSearch('Total'), ['web service']];

        yield 'search in an author' => [static fn (CommentCriteria $criteria): CommentCriteria => $criteria->withSearch('night'), ['db host']];

        yield 'search in a text' => [static fn (CommentCriteria $criteria): CommentCriteria => $criteria->withSearch('fan'), ['db service']];

        yield 'host name' => [static fn (CommentCriteria $criteria, string $tag): CommentCriteria => $criteria->withHostName("{$tag}-web"), ['web host', 'web service']];

        yield 'service name is the display name' => [static fn (CommentCriteria $criteria): CommentCriteria => $criteria->withServiceName('traffic'), ['web service']];

        yield 'service name is not the technical description' => [static fn (CommentCriteria $criteria): CommentCriteria => $criteria->withServiceName('meta_'), []];

        yield 'author' => [static fn (CommentCriteria $criteria): CommentCriteria => $criteria->withAuthor('jdo'), ['web host', 'web service']];

        yield 'text' => [static fn (CommentCriteria $criteria): CommentCriteria => $criteria->withCommentText('replaced'), ['web host']];

        yield 'host comments' => [static fn (CommentCriteria $criteria): CommentCriteria => $criteria->withResourceType(MonitoredResourceTypeEnum::Host), ['web host', 'db host']];

        yield 'service comments' => [static fn (CommentCriteria $criteria): CommentCriteria => $criteria->withResourceType(MonitoredResourceTypeEnum::Service), ['web service', 'db service']];

        yield 'persistent' => [static fn (CommentCriteria $criteria): CommentCriteria => $criteria->withPersistent(true), ['web host', 'db service']];

        yield 'not persistent' => [static fn (CommentCriteria $criteria): CommentCriteria => $criteria->withPersistent(false), ['web service', 'db host']];

        yield 'a percent sign is taken literally' => [static fn (CommentCriteria $criteria): CommentCriteria => $criteria->withCommentText('100%'), ['web service']];

        yield 'an underscore is taken literally' => [static fn (CommentCriteria $criteria): CommentCriteria => $criteria->withCommentText('a_b'), ['db host']];

        yield 'filters combine' => [static fn (CommentCriteria $criteria): CommentCriteria => $criteria->withAuthor('jdoe')->withResourceType(MonitoredResourceTypeEnum::Service), ['web service']];
    }

    /**
     * @param \Closure(CommentCriteria, string): CommentCriteria $filter given the tag every host name holds
     * @param list<string> $expected the comments kept, most recent first
     */
    #[DataProvider('provideFilters')]
    public function testTheFilters(\Closure $filter, array $expected): void
    {
        $webId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $trafficId = $this->insertService($webId, 'meta_3', displayName: 'Total traffic');
        $dbId = $this->insertHost("{$this->tag}-db", $this->pollerId);
        $fanId = $this->insertService($dbId, 'hardware', displayName: '');
        $comments = [
            $this->insertComment($webId, columns: ['author' => 'jdoe', 'data' => 'Disk replaced', 'persistent' => 1, 'entry_time' => 1_700_000_004]) => 'web host',
            $this->insertComment($webId, $trafficId, ['author' => 'jdoe', 'data' => 'Link at 100%', 'persistent' => 0, 'entry_time' => 1_700_000_003]) => 'web service',
            $this->insertComment($dbId, columns: ['author' => 'night-shift', 'data' => 'Index a_b rebuilt', 'persistent' => null, 'entry_time' => 1_700_000_002]) => 'db host',
            $this->insertComment($dbId, $fanId, ['author' => 'admin', 'data' => 'Fan 1000 rpm, axb', 'persistent' => 1, 'entry_time' => 1_700_000_001]) => 'db service',
        ];

        $criteria = $filter($this->taggedCriteria(TestActingUsers::unrestricted())->withSort('entry_time', SortDirectionEnum::DESC), $this->tag);
        $ids = $this->idsOf($this->repository->findAll($criteria));

        self::assertSame($expected, array_map(static fn (int $id): string => $comments[$id], $ids));
    }

    /**
     * @return iterable<string, array{string, SortDirectionEnum, list<string>}>
     */
    public static function provideSorts(): iterable
    {
        yield 'entry time ascending' => ['entry_time', SortDirectionEnum::ASC, ['c', 'b', 'a', 'd']];

        yield 'entry time descending' => ['entry_time', SortDirectionEnum::DESC, ['d', 'a', 'b', 'c']];

        // equal names fall back to the most recently stored first
        yield 'host name' => ['host_name', SortDirectionEnum::ASC, ['b', 'a', 'd', 'c']];

        // host comments, without service name, come first
        yield 'service name' => ['service_name', SortDirectionEnum::ASC, ['c', 'b', 'a', 'd']];

        yield 'author' => ['author', SortDirectionEnum::DESC, ['c', 'd', 'b', 'a']];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('provideSorts')]
    public function testTheSorts(string $field, SortDirectionEnum $direction, array $expected): void
    {
        $alphaId = $this->insertHost("{$this->tag}-alpha", $this->pollerId);
        $betaId = $this->insertHost("{$this->tag}-beta", $this->pollerId);
        // the broker gives every service a display name, its description unless set otherwise
        $pingId = $this->insertService($alphaId, 'ping', displayName: 'ping');
        $zabbixId = $this->insertService($betaId, 'zz', displayName: 'Zabbix');
        $comments = [
            $this->insertComment($alphaId, $pingId, ['author' => 'amy', 'entry_time' => 1_700_000_003]) => 'a',
            $this->insertComment($alphaId, $pingId, ['author' => 'bob', 'entry_time' => 1_700_000_002]) => 'b',
            $this->insertComment($betaId, columns: ['author' => 'dan', 'entry_time' => 1_700_000_001]) => 'c',
            $this->insertComment($betaId, $zabbixId, ['author' => 'cat', 'entry_time' => 1_700_000_004]) => 'd',
        ];

        $ids = $this->listedIds($this->taggedCriteria(TestActingUsers::unrestricted())->withSort($field, $direction));

        self::assertSame($expected, array_map(static fn (int $id): string => $comments[$id], $ids));
    }

    public function testAPageHoldsItsShareOfTheCommentsAndCountsThemAll(): void
    {
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $ids = [];
        foreach ([1, 2, 3, 4, 5] as $second) {
            $ids[] = $this->insertComment($hostId, columns: ['entry_time' => 1_700_000_000 + $second]);
        }

        $page = $this->repository->findAll(
            $this->taggedCriteria(TestActingUsers::unrestricted())->withSort('entry_time', SortDirectionEnum::DESC)->withPagination(new Pagination(2, 2)),
        );

        self::assertInstanceOf(Paginator::class, $page);
        self::assertSame(5, $page->getTotalItems());
        self::assertSame(2, $page->getCurrentPage());
        self::assertSame(2, $page->getItemsPerPage());
        self::assertSame([$ids[2], $ids[1]], $this->idsOf($page));
    }

    public function testWithoutPaginationEveryCommentIsListedAndCounted(): void
    {
        $hostId = $this->insertHost("{$this->tag}-web", $this->pollerId);
        $this->insertComment($hostId);
        $this->insertComment($hostId);
        $this->insertComment($hostId);

        $comments = $this->repository->findAll($this->taggedCriteria(TestActingUsers::unrestricted()));

        self::assertNotInstanceOf(Paginator::class, $comments);
        self::assertCount(3, $comments);
    }

    private function taggedCriteria(ActingUser $actor): CommentCriteria
    {
        return CommentCriteria::forActor($actor)->withHostName($this->tag);
    }

    /**
     * @return list<int> the ids of the comments listed among the hosts of this test, most recent first unless
     *                   sorted otherwise
     */
    private function listedIds(CommentCriteria $criteria): array
    {
        if ($criteria->getSort() === []) {
            $criteria = $criteria->withSort('entry_time', SortDirectionEnum::DESC);
        }

        return $this->idsOf($this->repository->findAll($criteria->withHostName($this->tag)));
    }

    /**
     * @param iterable<Comment> $comments
     *
     * @return list<int>
     */
    private function idsOf(iterable $comments): array
    {
        $ids = [];
        foreach ($comments as $comment) {
            $ids[] = $comment->id()->value;
        }

        return $ids;
    }
}
