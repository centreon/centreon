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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Dbal;

use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategory;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryAlias;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryComment;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryId;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryName;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\LinkedHostCounts;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Repository\Criteria\HostCategoryCriteria;
use App\MonitoringConfiguration\Infrastructure\Dbal\DbalHostCategoryRepository;
use App\MonitoringConfiguration\Infrastructure\Dbal\HostCategoryTransformer;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Security\Infrastructure\Dbal\DbalAccessGroupRepository;
use App\Security\Infrastructure\Dbal\DbalResourceAccessRepository;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\Paginator;
use App\Shared\Domain\Repository\SortDirectionEnum;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class DbalHostCategoryRepositoryTest extends KernelTestCase
{
    private Connection $connection;

    private Connection $realTimeConnection;

    private DbalHostCategoryRepository $repository;

    private string $tag;

    private int $lastAclGroupId = 0;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        /** @var Connection $realTimeConnection */
        $realTimeConnection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $this->realTimeConnection = $realTimeConnection;

        $this->repository = new DbalHostCategoryRepository(
            $this->connection,
            new HostCategoryTransformer(),
            new AccessScopeResolver(new DbalResourceAccessRepository($this->connection, $realTimeConnection, new DbalAccessGroupRepository($this->connection))),
        );

        // unique per test run so assertions are isolated from any pre-seeded host categories
        $this->tag = Uuid::v4()->toRfc4122();
    }

    public function testFindAllReturnsCategoriesAndExcludesSeverities(): void
    {
        $categoryName = "cat-{$this->tag}";
        $severityName = "sev-{$this->tag}";
        $this->insertHostCategory($categoryName);
        $this->insertHostCategory($severityName, level: 1);

        $names = $this->names($this->repository->findAll(HostCategoryCriteria::unscoped()));

        self::assertContains($categoryName, $names);
        self::assertNotContains($severityName, $names, 'A host severity (level IS NOT NULL) must not appear among host categories.');
    }

    public function testFindNamesByIdsResolvesCategories(): void
    {
        $categoryId = $this->insertHostCategory("names-{$this->tag}");

        $names = $this->repository->findNamesByIds(
            new Collection([new HostCategoryId($categoryId)], HostCategoryId::class)
        )->toArray();

        self::assertSame("names-{$this->tag}", $names[$categoryId]->value);
    }

    public function testFindNamesByIdsIgnoresSeverities(): void
    {
        $severityId = $this->insertHostCategory("sev-names-{$this->tag}", level: 1);

        $names = $this->repository->findNamesByIds(
            new Collection([new HostCategoryId($severityId)], HostCategoryId::class)
        );

        self::assertCount(0, $names);
    }

    public function testFindNamesByIdsReturnsNothingForAnEmptyInput(): void
    {
        self::assertCount(0, $this->repository->findNamesByIds(new Collection([], HostCategoryId::class)));
    }

    public function testFindAllFiltersByNameUsingLike(): void
    {
        $this->insertHostCategory("match-{$this->tag}");
        $this->insertHostCategory("other-{$this->tag}");

        $names = $this->names($this->repository->findAll(HostCategoryCriteria::unscoped()->withName("match-{$this->tag}")));

        self::assertSame(["match-{$this->tag}"], $names);
    }

    public function testFindAllPaginatesAndReturnsATotalAcrossAllPages(): void
    {
        $this->insertHostCategory("pg-{$this->tag}-A");
        $this->insertHostCategory("pg-{$this->tag}-B");
        $this->insertHostCategory("pg-{$this->tag}-C");

        // scope to our own rows via the name filter so pre-seeded categories cannot skew the total.
        // page 2 @ 1 item/page proves the OFFSET arithmetic (a page-1 request cannot).
        $result = $this->repository->findAll(
            HostCategoryCriteria::unscoped()->withName("pg-{$this->tag}-")->withPagination(new Pagination(2, 1))
        );

        self::assertInstanceOf(Paginator::class, $result);
        self::assertSame(3, $result->getTotalItems());
        // rows are ordered by hc_id (insertion order A, B, C), so page 2 is the second row
        self::assertSame(["pg-{$this->tag}-B"], $this->names($result));
    }

    public function testFindAllRestrictsToAccessibleCategoriesForARestrictedActor(): void
    {
        $accessibleName = "acl-in-{$this->tag}";
        $accessibleId = $this->insertHostCategory($accessibleName);
        $inaccessibleName = "acl-out-{$this->tag}";
        $this->insertHostCategory($inaccessibleName);
        // a severity whose id is granted to the actor: it must stay excluded because it is a
        // severity, proving a severity id in the ACL set is inert against the level IS NULL filter.
        $severityName = "acl-sev-{$this->tag}";
        $severityId = $this->insertHostCategory($severityName, level: 1);

        $actorId = new UserId($this->createContactRestrictedToHostCategories([$accessibleId, $severityId]));

        $names = $this->names($this->repository->findAll(HostCategoryCriteria::forActor(TestActingUsers::restricted($actorId->value))));

        self::assertContains($accessibleName, $names);
        self::assertNotContains($inaccessibleName, $names, 'A category not in the actor ACL is excluded.');
        self::assertNotContains($severityName, $names, 'A severity is excluded even when its id is granted in the ACL.');
        self::assertContains($inaccessibleName, $this->names($this->repository->findAll(HostCategoryCriteria::forActor(TestActingUsers::unrestricted($actorId->value)))), 'An unrestricted actor is not scoped by ACL.');
    }

    public function testFindAllReturnsAllCategoriesForAActorWithNoCategoryRestriction(): void
    {
        $categoryName = "acl-any-{$this->tag}";
        $this->insertHostCategory($categoryName);

        // ACL resource without any host-category relation → no restriction → sees every category
        $actorId = new UserId($this->createContactRestrictedToHostCategories([]));

        $names = $this->names($this->repository->findAll(HostCategoryCriteria::forActor(TestActingUsers::restricted($actorId->value))));

        self::assertContains($categoryName, $names);
    }

    public function testFindAllReturnsNoCategoryForAActorGrantedOnlySeverities(): void
    {
        $severityId = $this->insertHostCategory("sev-only-{$this->tag}", level: 1);
        $this->insertHostCategory("cat-{$this->tag}"); // a real category, but not granted to the actor

        // the actor's ACL grants only a severity → restricted, but to zero regular categories
        $actorId = new UserId($this->createContactRestrictedToHostCategories([$severityId]));

        $criteria = HostCategoryCriteria::forActor(TestActingUsers::restricted($actorId->value));

        self::assertSame([], $this->names($this->repository->findAll($criteria)), 'An actor granted only severities is restricted and sees no category.');

        $paginated = $this->repository->findAll($criteria->withPagination(new Pagination(1, 10)));
        self::assertInstanceOf(Paginator::class, $paginated, 'Pagination metadata must survive an empty ACL result.');
        self::assertSame(0, $paginated->getTotalItems());
        self::assertSame([], $this->names($paginated));
    }

    public function testFindAllFiltersByAliasByNameOrAliasAndByStatus(): void
    {
        $this->insertHostCategory("flt-a-{$this->tag}", alias: "alias-x-{$this->tag}");
        $this->insertHostCategory("flt-b-{$this->tag}", alias: "other-{$this->tag}", activate: '0');

        $criteria = HostCategoryCriteria::unscoped()->withName('flt-')->withNameOrAlias($this->tag);

        self::assertSame(["flt-a-{$this->tag}"], $this->names($this->repository->findAll($criteria->withAlias("alias-x-{$this->tag}"))));
        self::assertSame(["flt-a-{$this->tag}"], $this->names($this->repository->findAll($criteria->withActivated(true))));
        self::assertSame(["flt-b-{$this->tag}"], $this->names($this->repository->findAll($criteria->withActivated(false))));
        self::assertSame(["flt-a-{$this->tag}"], $this->names($this->repository->findAll(HostCategoryCriteria::unscoped()->withNameOrAlias("alias-x-{$this->tag}"))));
    }

    #[DataProvider('provideLikeWildcards')]
    public function testFindAllTakesLikeWildcardsLiterally(string $wildcard): void
    {
        foreach (["wild{$wildcard}{$this->tag}", "wildX{$this->tag}", "wild{$this->tag}"] as $name) {
            $this->insertHostCategory($name, alias: $name);
        }
        $value = "wild{$wildcard}{$this->tag}";
        $criteria = HostCategoryCriteria::unscoped();

        foreach ([$criteria->withName($value), $criteria->withAlias($value), $criteria->withNameOrAlias($value)] as $filtered) {
            self::assertSame([$value], $this->names($this->repository->findAll($filtered)));
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideLikeWildcards(): iterable
    {
        yield 'underscore' => ['_'];

        yield 'percent' => ['%'];

        yield 'backslash' => ['\\'];
    }

    public function testFindAllSortsByTheRequestedField(): void
    {
        $this->insertHostCategory("srt-{$this->tag}-A");
        $this->insertHostCategory("srt-{$this->tag}-B");

        $names = $this->names($this->repository->findAll(
            HostCategoryCriteria::unscoped()->withName("srt-{$this->tag}-")->withSort('name', SortDirectionEnum::DESC)
        ));

        self::assertSame(["srt-{$this->tag}-B", "srt-{$this->tag}-A"], $names);
    }

    public function testFindAllSortsByStatus(): void
    {
        $this->insertHostCategory("srt-st-{$this->tag}-A", activate: '1');
        $this->insertHostCategory("srt-st-{$this->tag}-B", activate: '0');
        $criteria = HostCategoryCriteria::unscoped()->withName("srt-st-{$this->tag}-");

        self::assertSame(
            ["srt-st-{$this->tag}-B", "srt-st-{$this->tag}-A"],
            $this->names($this->repository->findAll($criteria->withSort('activated', SortDirectionEnum::ASC))),
        );
        self::assertSame(
            ["srt-st-{$this->tag}-A", "srt-st-{$this->tag}-B"],
            $this->names($this->repository->findAll($criteria->withSort('activated', SortDirectionEnum::DESC))),
        );
    }

    public function testFindAllSkipsANamelessRow(): void
    {
        $this->connection->insert('hostcategories', ['hc_name' => '', 'hc_alias' => "nameless-{$this->tag}", 'hc_activate' => '1']);

        self::assertSame([], $this->names($this->repository->findAll(HostCategoryCriteria::unscoped()->withAlias("nameless-{$this->tag}"))));
    }

    public function testFindOneLoadsTheCategoryWithItsHostsAndHostTemplates(): void
    {
        $categoryId = $this->insertHostCategory("one-{$this->tag}", alias: 'An alias');
        $this->connection->update('hostcategories', ['hc_comment' => 'A comment', 'hc_activate' => '0'], ['hc_id' => $categoryId]);
        $hostId = $this->insertHostRow("one-host-{$this->tag}", '1');
        $templateId = $this->insertHostRow("one-tpl-{$this->tag}", '0');
        $this->link($categoryId, $hostId);
        $this->link($categoryId, $hostId); // the relation table has no unique key: a duplicate row is read once
        $this->link($categoryId, $templateId);

        $category = $this->repository->findOne(new HostCategoryId($categoryId), TestActingUsers::unrestricted(1));

        self::assertInstanceOf(HostCategory::class, $category);
        self::assertSame("one-{$this->tag}", $category->name->value);
        self::assertSame('An alias', $category->alias?->value);
        self::assertSame('A comment', $category->comment?->value);
        self::assertFalse($category->isActivated);
        self::assertSame([$hostId], array_map(static fn (HostId $id): int => $id->value, array_values($category->hostIds->toArray())));
        self::assertSame([$templateId], array_map(static fn (HostTemplateId $id): int => $id->value, array_values($category->hostTemplateIds->toArray())));
    }

    public function testFindOneReturnsNullForASeverityAnUnknownIdOrACategoryOutOfScope(): void
    {
        $severityId = $this->insertHostCategory("one-sev-{$this->tag}", level: 1);
        $grantedId = $this->insertHostCategory("one-in-{$this->tag}");
        $hiddenId = $this->insertHostCategory("one-out-{$this->tag}");
        $actor = TestActingUsers::restricted($this->createContactRestrictedToHostCategories([$grantedId]));

        self::assertNull($this->repository->findOne(new HostCategoryId($severityId), TestActingUsers::unrestricted(1)));
        self::assertNull($this->repository->findOne(new HostCategoryId(PHP_INT_MAX), TestActingUsers::unrestricted(1)));
        self::assertNull($this->repository->findOne(new HostCategoryId($hiddenId), $actor));
        $this->connection->insert('hostcategories', ['hc_name' => '', 'hc_activate' => '1']);
        self::assertNull($this->repository->findOne(new HostCategoryId((int) $this->connection->lastInsertId()), TestActingUsers::unrestricted(1)));
        self::assertInstanceOf(HostCategory::class, $this->repository->findOne(new HostCategoryId($grantedId), $actor));
    }

    public function testFindLinkedHostCountsCountsTheLinkedHostsByStatus(): void
    {
        $categoryId = $this->insertHostCategory("cnt-{$this->tag}");
        $emptyId = $this->insertHostCategory("cnt-empty-{$this->tag}");
        $this->link($categoryId, $this->insertHostRow("cnt-on-1-{$this->tag}", '1', '1'));
        $enabledId = $this->insertHostRow("cnt-on-2-{$this->tag}", '1', '1');
        $disabledId = $this->insertHostRow("cnt-off-{$this->tag}", '1', '0');
        // the relation table has no unique key: a host linked twice is counted once
        foreach ([$enabledId, $enabledId, $disabledId, $disabledId] as $hostId) {
            $this->link($categoryId, $hostId);
        }
        // neither counted, as in legacy: a template, and a host neither enabled nor disabled
        $this->link($categoryId, $this->insertHostRow("cnt-tpl-{$this->tag}", '0', '1'));
        $this->link($categoryId, $this->insertHostRow("cnt-other-{$this->tag}", '1', '2'));

        $counts = $this->repository->findLinkedHostCounts(
            new Collection([new HostCategoryId($categoryId), new HostCategoryId($emptyId)], HostCategoryId::class),
            TestActingUsers::unrestricted(1),
        )->toArray();

        self::assertEquals(new LinkedHostCounts(enabled: 2, disabled: 1), $counts[$categoryId]);
        self::assertEquals(new LinkedHostCounts(), $counts[$emptyId]);
    }

    public function testFindLinkedHostCountsCountsOnlyTheHostsARestrictedActorCanSee(): void
    {
        $categoryId = $this->insertHostCategory("cnt-acl-{$this->tag}");
        $visibleId = $this->insertHostRow("cnt-acl-in-{$this->tag}", '1', '1');
        $this->link($categoryId, $visibleId);
        $this->link($categoryId, $this->insertHostRow("cnt-acl-out-{$this->tag}", '1', '1'));
        $actor = TestActingUsers::restricted($this->createContactRestrictedToHostCategories([]));
        $this->realTimeConnection->insert('centreon_acl', ['group_id' => $this->lastAclGroupId, 'host_id' => $visibleId]);

        $counts = $this->repository->findLinkedHostCounts(new Collection([new HostCategoryId($categoryId)], HostCategoryId::class), $actor)->toArray();

        self::assertEquals(new LinkedHostCounts(enabled: 1), $counts[$categoryId]);
    }

    public function testFindLinkedHostCountsReturnsNothingForAnEmptyInput(): void
    {
        self::assertCount(0, $this->repository->findLinkedHostCounts(new Collection([], HostCategoryId::class), TestActingUsers::unrestricted(1)));
    }

    public function testIsNameUsedMatchesACategoryOrASeverityWhateverTheCase(): void
    {
        $this->insertHostCategory("used-cat-{$this->tag}");
        $this->insertHostCategory("used-sev-{$this->tag}", level: 1);

        self::assertTrue($this->repository->isNameUsed(new HostCategoryName(mb_strtoupper("used-cat-{$this->tag}"))));
        self::assertTrue($this->repository->isNameUsed(new HostCategoryName("used-sev-{$this->tag}")));
        self::assertFalse($this->repository->isNameUsed(new HostCategoryName("unused-{$this->tag}")));
    }

    public function testIsNameUsedLeavesOutTheGivenCategory(): void
    {
        $categoryId = $this->insertHostCategory("own-{$this->tag}");
        $otherId = $this->insertHostCategory("other-{$this->tag}");
        $name = new HostCategoryName(mb_strtoupper("own-{$this->tag}"));

        self::assertFalse($this->repository->isNameUsed($name, except: new HostCategoryId($categoryId)));
        self::assertTrue($this->repository->isNameUsed($name, except: new HostCategoryId($otherId)));
    }

    public function testAddStoresTheCategoryWithItsLinksAndAssignsItsId(): void
    {
        $hostId = $this->insertHostRow("add-host-{$this->tag}", '1');
        $templateId = $this->insertHostRow("add-tpl-{$this->tag}", '0');
        $category = new HostCategory(
            id: null,
            name: new HostCategoryName("add-{$this->tag}"),
            alias: new HostCategoryAlias('An alias'),
            comment: new HostCategoryComment('A comment'),
            isActivated: false,
            hostIds: new Collection([new HostId($hostId)], HostId::class),
            hostTemplateIds: new Collection([new HostTemplateId($templateId)], HostTemplateId::class),
        );

        $this->repository->add($category);

        self::assertSame(
            ['hc_name' => "add-{$this->tag}", 'hc_alias' => 'An alias', 'hc_comment' => 'A comment', 'hc_activate' => '0', 'level' => null, 'icon_id' => null],
            $this->connection->fetchAssociative(
                'SELECT hc_name, hc_alias, hc_comment, hc_activate, level, icon_id FROM hostcategories WHERE hc_id = ?',
                [$category->id()->value],
            ),
        );
        $linkedIds = $this->connection->fetchFirstColumn(
            'SELECT host_host_id FROM hostcategories_relation WHERE hostcategories_hc_id = ? ORDER BY host_host_id',
            [$category->id()->value],
        );
        self::assertEquals([$hostId, $templateId], $linkedIds);
    }

    public function testAddLeavesTheOptionalColumnsEmpty(): void
    {
        $category = new HostCategory(id: null, name: new HostCategoryName("add-bare-{$this->tag}"));

        $this->repository->add($category);

        self::assertSame(
            ['hc_alias' => null, 'hc_comment' => null, 'hc_activate' => '1'],
            $this->connection->fetchAssociative('SELECT hc_alias, hc_comment, hc_activate FROM hostcategories WHERE hc_id = ?', [$category->id()->value]),
        );
        self::assertFalse($this->connection->fetchOne(
            'SELECT 1 FROM hostcategories_relation WHERE hostcategories_hc_id = ?',
            [$category->id()->value],
        ));
    }

    public function testUpdateStoresTheRowAndReplacesTheLinksToHostsAndHostTemplatesOnly(): void
    {
        $keptHostId = $this->insertHostRow("kept-{$this->tag}", '1');
        $droppedHostId = $this->insertHostRow("dropped-{$this->tag}", '1');
        $droppedTemplateId = $this->insertHostRow("dropped-tpl-{$this->tag}", '0');
        $newTemplateId = $this->insertHostRow("new-tpl-{$this->tag}", '0');
        $metaHostId = $this->insertHostRow("meta-{$this->tag}", '2');
        $categoryId = $this->insertHostCategory("before-{$this->tag}", alias: 'Before');
        foreach ([$keptHostId, $droppedHostId, $droppedTemplateId, $metaHostId] as $hostId) {
            $this->link($categoryId, $hostId);
        }
        $otherCategoryId = $this->insertHostCategory("other-{$this->tag}", alias: 'Other');
        $this->link($otherCategoryId, $droppedHostId);

        $this->repository->update(new HostCategory(
            id: new HostCategoryId($categoryId),
            name: new HostCategoryName("after-{$this->tag}"),
            alias: new HostCategoryAlias('After'),
            comment: new HostCategoryComment('A comment'),
            isActivated: false,
            hostIds: new Collection([new HostId($keptHostId)], HostId::class),
            hostTemplateIds: new Collection([new HostTemplateId($newTemplateId)], HostTemplateId::class),
        ));

        self::assertSame(
            ['hc_name' => "after-{$this->tag}", 'hc_alias' => 'After', 'hc_comment' => 'A comment', 'hc_activate' => '0', 'level' => null],
            $this->connection->fetchAssociative('SELECT hc_name, hc_alias, hc_comment, hc_activate, level FROM hostcategories WHERE hc_id = ?', [$categoryId]),
        );
        $linkedIds = $this->connection->fetchFirstColumn(
            'SELECT host_host_id FROM hostcategories_relation WHERE hostcategories_hc_id = ? ORDER BY host_host_id',
            [$categoryId],
        );
        self::assertEquals([$keptHostId, $newTemplateId, $metaHostId], $linkedIds);
        self::assertEquals(
            [$droppedHostId],
            $this->connection->fetchFirstColumn('SELECT host_host_id FROM hostcategories_relation WHERE hostcategories_hc_id = ?', [$otherCategoryId]),
        );
    }

    public function testUpdateActivationStatusChangesOnlyTheActivation(): void
    {
        $hostId = $this->insertHostRow("linked-{$this->tag}", '1');
        $categoryId = $this->insertHostCategory("status-{$this->tag}", alias: 'Status');
        $this->link($categoryId, $hostId);

        $this->repository->updateActivationStatus(new HostCategoryId($categoryId), false);

        self::assertSame(
            ['hc_name' => "status-{$this->tag}", 'hc_alias' => 'Status', 'hc_activate' => '0'],
            $this->connection->fetchAssociative('SELECT hc_name, hc_alias, hc_activate FROM hostcategories WHERE hc_id = ?', [$categoryId]),
        );
        self::assertEquals(
            [$hostId],
            $this->connection->fetchFirstColumn('SELECT host_host_id FROM hostcategories_relation WHERE hostcategories_hc_id = ?', [$categoryId]),
        );
    }

    /**
     * @param \IteratorAggregate<int, HostCategory>&\Countable $result
     *
     * @return list<string>
     */
    private function names(\IteratorAggregate&\Countable $result): array
    {
        return array_values(array_map(
            static fn (HostCategory $hostCategory): string => $hostCategory->name->value,
            iterator_to_array($result)
        ));
    }

    private function insertHostCategory(string $name, ?int $level = null, ?string $alias = null, string $activate = '1'): int
    {
        // a host category with a level is a host "severity"; a levelless one is a regular category
        $this->connection->insert('hostcategories', ['hc_name' => $name, 'hc_alias' => $alias, 'hc_activate' => $activate, 'level' => $level]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param '0'|'1'|'2' $register
     * @param '0'|'1'|'2' $activate
     */
    private function insertHostRow(string $name, string $register, string $activate = '1'): int
    {
        $this->connection->insert('host', ['host_name' => $name, 'host_register' => $register, 'host_activate' => $activate]);

        return (int) $this->connection->lastInsertId();
    }

    private function link(int $categoryId, int $hostId): void
    {
        $this->connection->insert('hostcategories_relation', ['hostcategories_hc_id' => $categoryId, 'host_host_id' => $hostId]);
    }

    /**
     * @param list<int> $accessibleHostCategoryIds empty means the ACL resource carries no host-category restriction
     */
    private function createContactRestrictedToHostCategories(array $accessibleHostCategoryIds): int
    {
        $alias = "actor-{$this->tag}";
        $this->connection->insert('contact', [
            'contact_name' => $alias,
            'contact_alias' => $alias,
            'contact_admin' => '0',
            'contact_register' => '1',
            'contact_activate' => '1',
            'contact_email' => $alias . '@email.com',
        ]);
        $contactId = (int) $this->connection->lastInsertId();

        $this->connection->insert('acl_groups', [
            'acl_group_name' => "group-{$this->tag}",
            'acl_group_alias' => "group-{$this->tag}",
            'acl_group_activate' => '1',
        ]);
        $aclGroupId = (int) $this->connection->lastInsertId();

        $this->connection->insert('acl_group_contacts_relations', [
            'acl_group_id' => $aclGroupId,
            'contact_contact_id' => $contactId,
        ]);

        $this->connection->insert('acl_resources', [
            'acl_res_name' => "resource-{$this->tag}",
            'acl_res_alias' => "resource-{$this->tag}",
            'acl_res_activate' => '1',
        ]);
        $aclResId = (int) $this->connection->lastInsertId();

        $this->connection->insert('acl_res_group_relations', [
            'acl_res_id' => $aclResId,
            'acl_group_id' => $aclGroupId,
        ]);

        $this->lastAclGroupId = $aclGroupId;

        foreach ($accessibleHostCategoryIds as $hostCategoryId) {
            $this->connection->insert('acl_resources_hc_relations', [
                'acl_res_id' => $aclResId,
                'hc_id' => $hostCategoryId,
            ]);
        }

        return $contactId;
    }
}
