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

use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplate;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateBaseEnum;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateComment;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateName;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateUsage;
use App\MonitoringConfiguration\Domain\Exception\GraphTemplateNotFoundException;
use App\MonitoringConfiguration\Domain\Repository\Criteria\GraphTemplateCriteria;
use App\MonitoringConfiguration\Infrastructure\Dbal\DbalGraphTemplateRepository;
use App\MonitoringConfiguration\Infrastructure\Dbal\GraphTemplateTransformer;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\Paginator;
use App\Shared\Domain\Repository\SortDirectionEnum;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;
use Webmozart\Assert\Assert;

final class DbalGraphTemplateRepositoryTest extends KernelTestCase
{
    private Connection $connection;

    private DbalGraphTemplateRepository $repository;

    private string $tag;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        // constructed directly from the always-public DBAL connection, as the sibling Dbal tests do
        $this->repository = new DbalGraphTemplateRepository($this->connection, new GraphTemplateTransformer());

        // unique per test run so assertions are isolated from any pre-seeded graph templates
        $this->tag = Uuid::v4()->toRfc4122();
    }

    public function testItSkipsRowsWithoutAName(): void
    {
        $validId = $this->insertGraphTemplate("graph-{$this->tag}");
        $nullNameId = $this->insertGraphTemplate(null);
        $emptyNameId = $this->insertGraphTemplate('');

        // no name filter: a LIKE filter would exclude NULL names by itself and hide a missing guard
        $ids = $this->ids($this->repository->findAll());

        self::assertContains($validId, $ids);
        self::assertNotContains($nullNameId, $ids, 'A graph template with a NULL name is skipped.');
        self::assertNotContains($emptyNameId, $ids, 'A graph template with an empty name is skipped.');
    }

    public function testItOrdersById(): void
    {
        // inserted in reverse alphabetical order: an order by name would list them the other way round
        $this->insertGraphTemplate("b-{$this->tag}");
        $this->insertGraphTemplate("a-{$this->tag}");

        $names = $this->names($this->repository->findAll((new GraphTemplateCriteria())->withName($this->tag)));

        self::assertSame(["b-{$this->tag}", "a-{$this->tag}"], $names);
    }

    public function testItFiltersByNameLike(): void
    {
        $this->insertGraphTemplate("prefix-match-{$this->tag}-suffix");
        $this->insertGraphTemplate("other-{$this->tag}");

        $names = $this->names($this->repository->findAll((new GraphTemplateCriteria())->withName("match-{$this->tag}")));

        self::assertSame(["prefix-match-{$this->tag}-suffix"], $names);
    }

    public function testItPaginatesAndCountsAcrossPages(): void
    {
        $this->insertGraphTemplate("pg-{$this->tag}-A");
        $this->insertGraphTemplate("pg-{$this->tag}-B");
        $this->insertGraphTemplate("pg-{$this->tag}-C");

        // page 2 @ 1 item/page proves the OFFSET arithmetic (a page-1 request cannot)
        $result = $this->repository->findAll(
            (new GraphTemplateCriteria())->withName("pg-{$this->tag}-")->withPagination(new Pagination(2, 1))
        );

        self::assertInstanceOf(Paginator::class, $result);
        self::assertSame(3, $result->getTotalItems());
        self::assertSame(["pg-{$this->tag}-B"], $this->names($result));
    }

    public function testFindNamesByIdsReturnsTheNamesIndexedById(): void
    {
        $firstId = $this->insertGraphTemplate("graph-a-{$this->tag}");
        $secondId = $this->insertGraphTemplate("graph-b-{$this->tag}");

        $names = $this->findNamesByIds($firstId, $secondId);

        // Indexed by id, in no particular order: the query has no ORDER BY.
        self::assertCount(2, $names);
        self::assertSame("graph-a-{$this->tag}", $names[$firstId]);
        self::assertSame("graph-b-{$this->tag}", $names[$secondId]);
    }

    public function testFindNamesByIdsLeavesOutAnUnknownOrNamelessTemplate(): void
    {
        $namelessId = $this->insertGraphTemplate(null);

        self::assertSame([], $this->findNamesByIds($namelessId, $namelessId + 1000000));
    }

    public function testFindNamesByIdsWithoutIdsIsEmpty(): void
    {
        self::assertCount(0, $this->repository->findNamesByIds(new Collection([], GraphTemplateId::class)));
    }

    public function testItSortsByTheCriteriaThenById(): void
    {
        $this->insertGraphTemplate("s-{$this->tag}-b", ['base' => 1000]);
        $this->insertGraphTemplate("s-{$this->tag}-a", ['base' => 1024]);
        $this->insertGraphTemplate("s-{$this->tag}-c", ['base' => 1024]);

        $criteria = (new GraphTemplateCriteria())->withSearch("s-{$this->tag}-")
            ->withSort('base', SortDirectionEnum::DESC)
            ->withSort('name', SortDirectionEnum::ASC);

        self::assertSame(["s-{$this->tag}-a", "s-{$this->tag}-c", "s-{$this->tag}-b"], $this->names($this->repository->findAll($criteria)));
    }

    public function testTheNameFiltersMatchLikeWildcardsLiterally(): void
    {
        $this->insertGraphTemplate("w-{$this->tag}-100%");
        $this->insertGraphTemplate("w-{$this->tag}-1000");

        $criteria = (new GraphTemplateCriteria())->withName("{$this->tag}-100%")->withSearch('w-');

        self::assertSame(["w-{$this->tag}-100%"], $this->names($this->repository->findAll($criteria)));
    }

    public function testGetByIdReadsTheExposedSettings(): void
    {
        $id = $this->insertGraphTemplate("graph-{$this->tag}", ['base' => 1024, 'lower_limit' => -2.5, 'comment' => "line\nbreak"]);

        $template = $this->repository->getById(new GraphTemplateId($id));

        self::assertSame("graph-{$this->tag}", $template->name->value);
        self::assertSame(GraphTemplateBaseEnum::Binary, $template->base);
        self::assertSame(-2.5, $template->minimumValue);
        self::assertFalse($template->isDefault);
        self::assertSame("line\nbreak", $template->comment?->value);
    }

    public function testANamelessTemplateIsNotFound(): void
    {
        $id = $this->insertGraphTemplate(null);

        $this->expectException(GraphTemplateNotFoundException::class);

        $this->repository->getById(new GraphTemplateId($id));
    }

    public function testFindByIdsLeavesOutTheUnknownIds(): void
    {
        $id = $this->insertGraphTemplate("graph-{$this->tag}");

        $found = $this->repository->findByIds(new Collection([new GraphTemplateId($id), new GraphTemplateId($id + 1000000)], GraphTemplateId::class));

        self::assertSame([$id], $this->ids($found));
    }

    public function testAddWritesTheSettingsTheLegacyGraphsRead(): void
    {
        $template = new GraphTemplate(null, new GraphTemplateName("graph-{$this->tag}"), GraphTemplateBaseEnum::Binary, 0.25, false, new GraphTemplateComment('note'));

        $this->repository->add($template);

        self::assertSame([
            'name' => "graph-{$this->tag}",
            'vertical_label' => "graph-{$this->tag}",
            'width' => 550,
            'height' => 140,
            'base' => 1024,
            'lower_limit' => 0.25,
            'upper_limit' => null,
            'size_to_max' => 0,
            'default_tpl1' => '0',
            'stacked' => null,
            'split_component' => '0',
            'scaled' => '1',
            'comment' => 'note',
        ], $this->stored($template->id()->value));
    }

    public function testAddCopyCopiesEveryColumnButTheNameAndTheDefaultFlag(): void
    {
        $originalId = $this->insertGraphTemplate("graph-{$this->tag}", [
            'vertical_label' => 'Bytes', 'width' => 600, 'height' => 200, 'base' => null, 'lower_limit' => 1, 'upper_limit' => 99,
            'size_to_max' => 1, 'default_tpl1' => '1', 'stacked' => '1', 'split_component' => null, 'scaled' => '0', 'comment' => 'c',
        ]);
        $copy = $this->repository->getById(new GraphTemplateId($originalId))->duplicate(new GraphTemplateName("graph-{$this->tag}_1"));

        $this->repository->addCopy($copy, new GraphTemplateId($originalId));

        $expected = ['name' => "graph-{$this->tag}_1", 'default_tpl1' => '0'] + $this->stored($originalId);
        self::assertEquals($expected, $this->stored($copy->id()->value));
    }

    public function testAddCopyOfAnUnknownTemplateIsNotFound(): void
    {
        $this->expectException(GraphTemplateNotFoundException::class);

        $this->repository->addCopy(new GraphTemplate(null, new GraphTemplateName("graph-{$this->tag}")), new GraphTemplateId(999999999));
    }

    public function testUpdateLeavesTheNotExposedColumnsUntouched(): void
    {
        $id = $this->insertGraphTemplate("graph-{$this->tag}", ['vertical_label' => 'Bytes', 'width' => 600, 'upper_limit' => 99, 'scaled' => '0']);
        $before = $this->stored($id);
        $original = $this->repository->getById(new GraphTemplateId($id));

        $this->repository->update($original->with(
            name: new GraphTemplateName("renamed-{$this->tag}"),
            base: GraphTemplateBaseEnum::Binary,
            minimumValue: -1.0,
            comment: new GraphTemplateComment('note'),
        ), $original);

        self::assertEquals(
            ['name' => "renamed-{$this->tag}", 'base' => 1024, 'lower_limit' => -1.0, 'comment' => 'note'] + $before,
            $this->stored($id),
        );
    }

    public function testAnUpdateKeepsTheStoredDefaultFlag(): void
    {
        $id = $this->insertGraphTemplate("graph-{$this->tag}");
        $template = $this->repository->getById(new GraphTemplateId($id));
        $default = $this->repository->getById(new GraphTemplateId($this->insertGraphTemplate("default-{$this->tag}", ['default_tpl1' => '1'])));

        // both read before the first one became the default
        $this->repository->makeDefault(new GraphTemplateId($id));
        $this->repository->update($default->with(comment: new GraphTemplateComment('stale')), $default);
        $this->repository->update($template->with(comment: new GraphTemplateComment('stale')), $template);

        self::assertSame([$id], $this->defaultIds());
    }

    public function testMakingATemplateTheDefaultWithdrawsEveryOtherOne(): void
    {
        $firstId = $this->insertGraphTemplate("a-{$this->tag}", ['default_tpl1' => '1']);
        $secondId = $this->insertGraphTemplate("b-{$this->tag}", ['default_tpl1' => '1']);
        $id = $this->insertGraphTemplate("c-{$this->tag}");

        $this->repository->makeDefault(new GraphTemplateId($id));

        self::assertSame([$id], $this->defaultIds());
        self::assertSame('0', $this->stored($firstId)['default_tpl1']);
        self::assertSame('0', $this->stored($secondId)['default_tpl1']);

        $this->repository->makeDefault(new GraphTemplateId($id));

        self::assertSame([$id], $this->defaultIds(), 'making the default the default keeps it');
    }

    public function testAnUnknownTemplateCannotBecomeTheDefault(): void
    {
        $this->repository->withdrawDefault();
        $defaultId = $this->insertGraphTemplate("default-{$this->tag}", ['default_tpl1' => '1']);

        try {
            $this->repository->makeDefault(new GraphTemplateId(999_999_999));
            self::fail('An unknown template cannot become the default.');
        } catch (GraphTemplateNotFoundException) {
        }

        self::assertSame([$defaultId], $this->defaultIds(), 'the current default is kept');
    }

    public function testWithdrawingTheDefaultLeavesNone(): void
    {
        $this->insertGraphTemplate("a-{$this->tag}", ['default_tpl1' => '1']);

        $this->repository->withdrawDefault();

        self::assertSame([], $this->defaultIds());
    }

    public function testTheDefaultTemplateIsNotDeletedEvenWhenReadBeforeItBecameIt(): void
    {
        $id = $this->insertGraphTemplate("used-{$this->tag}");
        $this->useTemplate($id);
        $template = $this->repository->getById(new GraphTemplateId($id));
        $this->repository->makeDefault(new GraphTemplateId($id));

        self::assertFalse($this->repository->delete($template));
        self::assertTrue($this->repository->getById(new GraphTemplateId($id))->isDefault);
        self::assertSame(
            [$id],
            array_map(static fn (mixed $value): ?int => is_numeric($value) ? (int) $value : null, $this->connection->fetchFirstColumn('SELECT graph_id FROM command WHERE command_name = :tag', ['tag' => $this->tag])),
            'its commands keep it',
        );
    }

    public function testFindUsagesCountsTheObjectsNamingEachTemplate(): void
    {
        $usedId = $this->insertGraphTemplate("used-{$this->tag}");
        $unusedId = $this->insertGraphTemplate("unused-{$this->tag}");
        $this->useTemplate($usedId);

        $usages = $this->repository->findUsages(new Collection([new GraphTemplateId($usedId), new GraphTemplateId($unusedId)], GraphTemplateId::class));

        self::assertEquals([$usedId => new GraphTemplateUsage(2, 1, 1), $unusedId => new GraphTemplateUsage()], $usages->toArray());
    }

    public function testDeleteMakesItsUsersFallBackToTheDefault(): void
    {
        $id = $this->insertGraphTemplate("used-{$this->tag}");
        $this->useTemplate($id);

        self::assertTrue($this->repository->delete($this->repository->getById(new GraphTemplateId($id))));

        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM giv_graphs_template WHERE graph_id = :id', ['id' => $id]));
        $users = $this->connection->fetchAllAssociative(
            'SELECT graph_id FROM extended_service_information WHERE esi_notes = :tag
             UNION ALL SELECT graph_id FROM meta_service WHERE meta_name = :tag
             UNION ALL SELECT graph_id FROM command WHERE command_name = :tag',
            ['tag' => $this->tag],
        );
        self::assertSame([null, null, null, null], array_column($users, 'graph_id'));
    }

    public function testDeleteLeavesTheOtherTemplatesAndTheirUsersUntouched(): void
    {
        $id = $this->insertGraphTemplate("used-{$this->tag}");
        $this->useTemplate($id);
        $deletedTag = $this->tag;
        // the objects of the other template are named after another tag
        $this->tag .= '-other';
        $otherId = $this->insertGraphTemplate("other-{$this->tag}", ['comment' => 'kept']);
        $this->useTemplate($otherId);
        $before = $this->stored($otherId);

        self::assertTrue($this->repository->delete($this->repository->getById(new GraphTemplateId($id))));

        self::assertSame($before, $this->stored($otherId));
        self::assertSame([$otherId, $otherId, $otherId, $otherId], $this->usersOf($this->tag), 'the users of another template keep it');
        self::assertSame([null, null, null, null], $this->usersOf($deletedTag));
    }

    public function testUpdateLeavesTheOtherTemplatesUntouched(): void
    {
        $id = $this->insertGraphTemplate("graph-{$this->tag}");
        $otherId = $this->insertGraphTemplate("other-{$this->tag}", ['base' => 1000, 'comment' => 'kept']);
        $before = $this->stored($otherId);
        $original = $this->repository->getById(new GraphTemplateId($id));

        $this->repository->update($original->with(
            name: new GraphTemplateName("renamed-{$this->tag}"),
            base: GraphTemplateBaseEnum::Binary,
            comment: new GraphTemplateComment('note'),
        ), $original);

        self::assertSame($before, $this->stored($otherId));
    }

    public function testUpdateWritesOnlyWhatChanged(): void
    {
        $id = $this->insertGraphTemplate("graph-{$this->tag}", ['base' => 1000, 'comment' => 'note']);
        $original = $this->repository->getById(new GraphTemplateId($id));
        // changed by someone else since it was read
        $this->connection->update('giv_graphs_template', ['name' => "renamed-{$this->tag}", 'comment' => 'theirs'], ['graph_id' => $id]);

        $this->repository->update($original->with(base: GraphTemplateBaseEnum::Binary), $original);

        self::assertSame(
            ['name' => "renamed-{$this->tag}", 'base' => 1024, 'comment' => 'theirs'],
            array_intersect_key($this->stored($id), ['name' => true, 'base' => true, 'comment' => true]),
        );
    }

    public function testATemplateLegacyStoredHtmlEncodedReadsDecoded(): void
    {
        $name = "Mémoire & swap 'a' <b> {$this->tag}";
        $id = $this->insertGraphTemplate(htmlentities($name, ENT_QUOTES, 'UTF-8'), ['comment' => htmlentities("Bytes & \"bits\"\nété", ENT_QUOTES, 'UTF-8')]);

        $template = $this->repository->getById(new GraphTemplateId($id));

        self::assertSame($name, $template->name->value);
        self::assertSame("Bytes & \"bits\"\nété", $template->comment?->value);
        self::assertSame([$name], $this->names($this->repository->findAll((new GraphTemplateCriteria())->withSearch("Mémoire & swap 'a' <b> {$this->tag}"))));
        self::assertSame([$name], $this->names($this->repository->findAll((new GraphTemplateCriteria())->withName("& swap 'a' <b> {$this->tag}"))));
        self::assertSame([$id => $name], $this->findNamesByIds($id));
    }

    public function testANameLegacyStoredHtmlEncodedIsUsed(): void
    {
        $id = $this->insertGraphTemplate(htmlentities("Mémoire & swap {$this->tag}", ENT_QUOTES, 'UTF-8'));

        self::assertTrue($this->repository->isNameUsed(new GraphTemplateName("MÉMOIRE & SWAP {$this->tag}")));
        self::assertFalse($this->repository->isNameUsed(new GraphTemplateName("Mémoire & swap {$this->tag}"), new GraphTemplateId($id)));
    }

    public function testTheCopyOfATemplateLegacyStoredHtmlEncodedIsNamedAsItIs(): void
    {
        $originalId = $this->insertGraphTemplate(htmlentities("Mémoire & swap {$this->tag}", ENT_QUOTES, 'UTF-8'), ['comment' => 'a &amp; b']);
        $copy = $this->repository->getById(new GraphTemplateId($originalId))->duplicate(new GraphTemplateName("Mémoire & swap {$this->tag}_1"));

        $this->repository->addCopy($copy, new GraphTemplateId($originalId));

        $stored = $this->stored($copy->id()->value);
        self::assertSame("Mémoire & swap {$this->tag}_1", $stored['name']);
        self::assertSame('a &amp; b', $stored['comment'], 'the comment is copied as stored');
        self::assertSame('a & b', $this->repository->getById($copy->id())->comment?->value);
    }

    public function testAnUpdateWritesTheCommentAsItIsAndLeavesTheEncodedNameAsStored(): void
    {
        $storedName = htmlentities("a <b> & c {$this->tag}", ENT_QUOTES, 'UTF-8');
        $id = $this->insertGraphTemplate($storedName, ['comment' => 'old &amp; encoded']);
        $original = $this->repository->getById(new GraphTemplateId($id));

        $this->repository->update($original->with(comment: new GraphTemplateComment("new & <raw>\nété")), $original);

        $stored = $this->stored($id);
        self::assertSame($storedName, $stored['name'], 'the name left unchanged is not written back decoded');
        self::assertSame("new & <raw>\nété", $stored['comment']);
        self::assertSame("new & <raw>\nété", $this->repository->getById(new GraphTemplateId($id))->comment?->value);
    }

    public function testANameWithAForbiddenCharacterIsNeverWritten(): void
    {
        $id = $this->insertGraphTemplate(htmlentities("a <b> {$this->tag}", ENT_QUOTES, 'UTF-8'));
        $original = $this->repository->getById(new GraphTemplateId($id));

        foreach ([
            'update' => fn () => $this->repository->update($original->with(name: new GraphTemplateName("c <d> {$this->tag}")), $original),
            'add' => fn () => $this->repository->add(new GraphTemplate(null, new GraphTemplateName("c <d> {$this->tag}"))),
            'addCopy' => fn () => $this->repository->addCopy($original->duplicate(new GraphTemplateName("a <b> {$this->tag}_1")), new GraphTemplateId($id)),
        ] as $write => $call) {
            try {
                $call();
                self::fail("{$write} must refuse the name.");
            } catch (\InvalidArgumentException) {
            }
        }

        self::assertSame([], $this->names($this->repository->findAll((new GraphTemplateCriteria())->withName("<d> {$this->tag}"))));
        self::assertSame(htmlentities("a <b> {$this->tag}", ENT_QUOTES, 'UTF-8'), $this->stored($id)['name']);
    }

    public function testIsNameUsedComparesAsTheCollationDoes(): void
    {
        $id = $this->insertGraphTemplate("Graph-{$this->tag}");

        self::assertTrue($this->repository->isNameUsed(new GraphTemplateName("GRAPH-{$this->tag}")));
        self::assertFalse($this->repository->isNameUsed(new GraphTemplateName("GRAPH-{$this->tag}"), new GraphTemplateId($id)));
        self::assertFalse($this->repository->isNameUsed(new GraphTemplateName("other-{$this->tag}")));
    }

    /**
     * @param \IteratorAggregate<int, GraphTemplate>&\Countable $result
     *
     * @return list<string>
     */
    private function names(\IteratorAggregate&\Countable $result): array
    {
        return array_values(array_map(
            static fn (GraphTemplate $graphTemplate): string => $graphTemplate->name->value,
            iterator_to_array($result)
        ));
    }

    /**
     * @param \IteratorAggregate<int, GraphTemplate>&\Countable $result
     *
     * @return list<int>
     */
    private function ids(\IteratorAggregate&\Countable $result): array
    {
        return array_values(array_map(
            static fn (GraphTemplate $graphTemplate): int => $graphTemplate->id()->value,
            iterator_to_array($result)
        ));
    }

    /**
     * @param array<string, mixed> $columns
     */
    private function insertGraphTemplate(?string $name, array $columns = []): int
    {
        $this->connection->insert('giv_graphs_template', ['name' => $name] + $columns);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * Two services, a meta service and a command, all named after the test's tag.
     */
    private function useTemplate(int $id): void
    {
        foreach (['1', '0'] as $register) {
            $this->connection->insert('service', ['service_description' => $this->tag, 'service_register' => $register]);
            $serviceId = (int) $this->connection->lastInsertId();
            $this->connection->insert('extended_service_information', ['service_service_id' => $serviceId, 'graph_id' => $id, 'esi_notes' => $this->tag]);
        }
        $this->connection->insert('meta_service', ['meta_name' => $this->tag, 'graph_id' => $id]);
        $this->connection->insert('command', ['command_name' => $this->tag, 'command_line' => 'true', 'graph_id' => $id]);
    }

    /**
     * The template of each object useTemplate() made for the tag.
     *
     * @return list<?int>
     */
    private function usersOf(string $tag): array
    {
        $users = $this->connection->fetchFirstColumn(
            'SELECT graph_id FROM extended_service_information WHERE esi_notes = :tag
             UNION ALL SELECT graph_id FROM meta_service WHERE meta_name = :tag
             UNION ALL SELECT graph_id FROM command WHERE command_name = :tag',
            ['tag' => $tag],
        );

        return array_map(static fn (mixed $value): ?int => is_numeric($value) ? (int) $value : null, $users);
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(int $id): array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM giv_graphs_template WHERE graph_id = :id', ['id' => $id]);
        self::assertIsArray($row);
        unset($row['graph_id']);
        // the column types differ between drivers: compare numbers as numbers
        foreach (['width' => 'intval', 'height' => 'intval', 'base' => 'intval', 'size_to_max' => 'intval', 'lower_limit' => 'floatval', 'upper_limit' => 'floatval'] as $column => $cast) {
            if ($row[$column] !== null) {
                self::assertIsNumeric($row[$column]);
                $row[$column] = $cast($row[$column]);
            }
        }

        return $row;
    }

    /**
     * @return list<int>
     */
    private function defaultIds(): array
    {
        $ids = $this->connection->fetchFirstColumn("SELECT graph_id FROM giv_graphs_template WHERE default_tpl1 = '1' ORDER BY graph_id");
        Assert::allNumeric($ids);

        return array_map(intval(...), $ids);
    }

    /**
     * @return array<string> indexed by id
     */
    private function findNamesByIds(int ...$ids): array
    {
        $names = $this->repository->findNamesByIds(new Collection(
            array_map(static fn (int $id): GraphTemplateId => new GraphTemplateId($id), $ids),
            GraphTemplateId::class,
        ));

        return array_map(static fn (GraphTemplateName $name): string => $name->value, $names->toArray());
    }
}
