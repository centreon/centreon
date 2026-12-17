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

use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\CurveColorModeEnum;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\CurveLineColor;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\CurveOrder;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurve;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveComment;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveLegend;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveMetricName;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveName;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\HexColor;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\LegendValues;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\Transparency;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Exception\GraphCurveNotFoundException;
use App\MonitoringConfiguration\Domain\Repository\Criteria\GraphCurveCriteria;
use App\MonitoringConfiguration\Infrastructure\Dbal\DbalGraphCurveRepository;
use App\MonitoringConfiguration\Infrastructure\Dbal\GraphCurveTransformer;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\Paginator;
use App\Shared\Domain\Repository\SortDirectionEnum;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Each test runs in a transaction rolled back afterwards; every curve it adds is named after a tag of its own, so
 * that the listings filtered on it ignore the curves of the installation.
 */
final class DbalGraphCurveRepositoryTest extends KernelTestCase
{
    private Connection $connection;

    private DbalGraphCurveRepository $repository;

    private string $tag;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        $this->repository = new DbalGraphCurveRepository($connection, new GraphCurveTransformer());
        $this->tag = 'gc' . bin2hex(random_bytes(4));
    }

    public function testAnAddedCurveReadsBackWithEverySetting(): void
    {
        $curve = $this->curve(
            "{$this->tag}-rta",
            service: $this->pair(10, 20),
            legend: new GraphCurveLegend("Round 'trip'"),
            lineColor: CurveLineColor::manual(new HexColor('#FF0000')),
            isFilled: true,
            areaColor: new HexColor('#00ff00'),
            transparency: new Transparency(1),
            isInverted: true,
            isStacked: true,
            order: new CurveOrder(100),
            legendValues: new LegendValues(true, true, false),
            roundMinMax: true,
            comment: new GraphCurveComment("multi\nline"),
        );

        $this->repository->add($curve);

        self::assertEquals($curve, $this->repository->getById($curve->id()));
    }

    public function testANewCurveTakesTheLegacyDefaultsOfTheSettingsTheApiDoesNotExpose(): void
    {
        $curve = $this->curve("{$this->tag}-rta");

        $this->repository->add($curve);

        self::assertSame(
            ['ds_last' => '1', 'ds_total' => '0', 'ds_tickness' => 1, 'ds_hidecurve' => '0', 'ds_jumpline' => '0', 'ds_color_area_warn' => null, 'ds_color_area_crit' => null, 'ds_color_line_mode' => '1', 'ds_transparency' => '80', 'default_tpl1' => '0'],
            $this->storedColumns($curve->id()->value, ['ds_last', 'ds_total', 'ds_tickness', 'ds_hidecurve', 'ds_jumpline', 'ds_color_area_warn', 'ds_color_area_crit', 'ds_color_line_mode', 'ds_transparency', 'default_tpl1']),
        );
    }

    public function testAnUnknownCurveIsNotFound(): void
    {
        $this->expectException(GraphCurveNotFoundException::class);

        $this->repository->getById(new GraphCurveId(999_999_999));
    }

    public function testAnUpdateLeavesTheSettingsTheApiDoesNotExposeAsTheyAre(): void
    {
        $curve = $this->curve("{$this->tag}-rta");
        $this->repository->add($curve);
        $this->connection->update(DbalGraphCurveRepository::TABLE_NAME, ['ds_tickness' => 3, 'ds_jumpline' => '2', 'ds_color_area_warn' => '#FD9B27'], ['compo_id' => $curve->id()->value]);

        $updated = $curve->with(
            name: new GraphCurveName("{$this->tag}-renamed"),
            service: $this->pair(10, 20),
            lineColor: CurveLineColor::manual(new HexColor('#0000FF')),
            comment: new GraphCurveComment('updated'),
        );
        $this->repository->update($updated);

        self::assertEquals($updated, $this->repository->getById($curve->id()));
        self::assertSame(
            ['ds_tickness' => 3, 'ds_jumpline' => '2', 'ds_color_area_warn' => '#FD9B27'],
            $this->storedColumns($curve->id()->value, ['ds_tickness', 'ds_jumpline', 'ds_color_area_warn']),
        );
    }

    public function testAnAreaWithoutColourOfItsOwnIsStoredWithTheLineColourAndFollowsIt(): void
    {
        $curve = $this->curve("{$this->tag}-rta", lineColor: CurveLineColor::manual(new HexColor('#FF0000')), isFilled: true);
        $this->repository->add($curve);

        self::assertSame(['ds_color_area' => '#FF0000'], $this->storedColumns($curve->id()->value, ['ds_color_area']), 'as the graphs and legacy read it');
        $read = $this->repository->getById($curve->id());
        self::assertNull($read->areaColor);

        $this->repository->update($read->with(lineColor: CurveLineColor::manual(new HexColor('#00FF00'))));
        self::assertSame(['ds_color_area' => '#00FF00'], $this->storedColumns($curve->id()->value, ['ds_color_area']));
        self::assertNull($this->repository->getById($curve->id())->areaColor);

        $this->repository->update($this->repository->getById($curve->id())->with(lineColor: CurveLineColor::random(new HexColor('#00FF00'))));
        self::assertSame(['ds_color_area' => null], $this->storedColumns($curve->id()->value, ['ds_color_area']), 'the graphs fill it with the colour they pick');
    }

    public function testAnEditKeepsTheValuesLegacyStoredInAFormTheApiCannotExpress(): void
    {
        $this->connection->insert(DbalGraphCurveRepository::TABLE_NAME, [
            'name' => "{$this->tag}-legacy",
            'ds_name' => "{$this->tag}-legacy",
            'ds_color_line_mode' => '0',
            'ds_color_line' => '#FF000080',
            'ds_filled' => '1',
            'ds_color_area' => '#00FF0080',
            'ds_transparency' => '50%',
        ]);
        $id = new GraphCurveId((int) $this->connection->lastInsertId());
        $this->connection->insert(DbalGraphCurveRepository::TABLE_NAME, [
            'name' => "{$this->tag}-unreadable",
            'ds_name' => "{$this->tag}-unreadable",
            'ds_color_line_mode' => '0',
            'ds_color_line' => 'red',
            'ds_transparency' => '0',
        ]);
        $unreadableId = new GraphCurveId((int) $this->connection->lastInsertId());
        $columns = ['ds_color_line_mode', 'ds_color_line', 'ds_color_area', 'ds_transparency'];
        $before = $this->storedColumns($id->value, $columns);
        $unreadableBefore = $this->storedColumns($unreadableId->value, $columns);

        $curve = $this->repository->getById($id);
        self::assertSame('#FF0000', $curve->lineColor->color?->value);
        self::assertSame('#00FF00', $curve->areaColor?->value);
        self::assertSame(50, $curve->transparency->value);

        $this->repository->update($curve->with(comment: new GraphCurveComment('edited')));
        $this->repository->update($this->repository->getById($unreadableId)->with(comment: new GraphCurveComment('edited')));

        self::assertSame($before, $this->storedColumns($id->value, $columns));
        self::assertSame($unreadableBefore, $this->storedColumns($unreadableId->value, $columns));
        self::assertSame('edited', $this->repository->getById($id)->comment?->value);

        $this->repository->update($curve->with(transparency: new Transparency(20)));
        self::assertSame('20', $this->storedColumns($id->value, ['ds_transparency'])['ds_transparency'], 'a changed setting is written');
    }

    public function testAnUnknownCurveCannotBeUpdated(): void
    {
        $curve = $this->curve("{$this->tag}-rta");
        $this->repository->add($curve);
        $this->connection->delete(DbalGraphCurveRepository::TABLE_NAME, ['compo_id' => $curve->id()->value]);

        $this->expectException(GraphCurveNotFoundException::class);

        $this->repository->update($curve);
    }

    public function testAnUpdateKeepsTheStoredDefaultFlag(): void
    {
        $curve = $this->curve("{$this->tag}-rta", legend: new GraphCurveLegend('Round trip'));
        $this->repository->add($curve);
        $default = $this->curve("{$this->tag}-default", isDefault: true);
        $this->repository->add($default);

        // both read before the curve became the default
        $this->repository->makeDefault($curve->id());
        $this->repository->update($default);
        $this->repository->update($curve->with(legend: new GraphCurveLegend('Stale')));

        self::assertFalse($this->repository->getById($default->id())->isDefault);
        $current = $this->repository->getById($curve->id());
        self::assertTrue($current->isDefault);
        self::assertNull($current->legend, 'the default curve keeps no legend');
    }

    public function testMakingACurveTheDefaultWithdrawsEveryOtherOneAndClearsItsLegend(): void
    {
        $this->repository->withdrawDefault();
        $first = $this->curve("{$this->tag}-first", isDefault: true);
        $this->repository->add($first);
        $this->connection->insert(DbalGraphCurveRepository::TABLE_NAME, ['name' => "{$this->tag}-second", 'ds_name' => "{$this->tag}-second", 'default_tpl1' => '1']);
        $second = new GraphCurveId((int) $this->connection->lastInsertId());
        $curve = $this->curve("{$this->tag}-rta", legend: new GraphCurveLegend('Round trip'));
        $this->repository->add($curve);

        $this->repository->makeDefault($curve->id());

        self::assertSame([$curve->id()->value], $this->defaultIds());
        self::assertNull($this->repository->getById($curve->id())->legend);
        self::assertFalse($this->repository->getById($first->id())->isDefault);
        self::assertFalse($this->repository->getById($second)->isDefault);
    }

    public function testMakingTheDefaultTheDefaultKeepsIt(): void
    {
        $this->repository->withdrawDefault();
        $curve = $this->curve("{$this->tag}-default", isDefault: true);
        $this->repository->add($curve);

        $this->repository->makeDefault($curve->id());

        self::assertSame([$curve->id()->value], $this->defaultIds());
    }

    public function testAnUnknownCurveCannotBecomeTheDefault(): void
    {
        $default = $this->curve("{$this->tag}-default", isDefault: true);
        $this->repository->withdrawDefault();
        $this->repository->add($default);

        try {
            $this->repository->makeDefault(new GraphCurveId(999_999_999));
            self::fail('An unknown curve cannot become the default.');
        } catch (GraphCurveNotFoundException) {
        }

        self::assertSame([$default->id()->value], $this->defaultIds(), 'the current default is kept');
    }

    public function testWithdrawingTheDefaultLeavesNone(): void
    {
        $this->repository->add($this->curve("{$this->tag}-default", isDefault: true));

        $this->repository->withdrawDefault();

        self::assertSame([], $this->defaultIds());
    }

    public function testACopyTakesTheSettingsTheApiDoesNotExposeFromItsOriginal(): void
    {
        $original = $this->curve("{$this->tag}-rta", service: $this->pair(10, 20));
        $this->repository->add($original);
        $this->connection->update(DbalGraphCurveRepository::TABLE_NAME, ['ds_last' => '0', 'ds_total' => '1', 'ds_tickness' => 2, 'ds_hidecurve' => '1', 'ds_jumpline' => '3', 'ds_color_area_warn' => '#FD9B27', 'ds_color_area_crit' => '#FF4A4A'], ['compo_id' => $original->id()->value]);

        $copy = $original->duplicate(new GraphCurveName("{$this->tag}-rta_1"));
        $this->repository->addCopy($copy, $original->id());

        self::assertNotSame($original->id()->value, $copy->id()->value);
        self::assertEquals($copy, $this->repository->getById($copy->id()));
        $hidden = ['ds_last', 'ds_total', 'ds_tickness', 'ds_hidecurve', 'ds_jumpline', 'ds_color_area_warn', 'ds_color_area_crit'];
        self::assertSame($this->storedColumns($original->id()->value, $hidden), $this->storedColumns($copy->id()->value, $hidden));
    }

    public function testACopyOfAnUnknownCurveIsNotFound(): void
    {
        $this->expectException(GraphCurveNotFoundException::class);

        $this->repository->addCopy($this->curve("{$this->tag}-copy"), new GraphCurveId(999_999_999));
    }

    public function testItDeletesACurve(): void
    {
        $curve = $this->curve("{$this->tag}-rta");
        $this->repository->add($curve);

        self::assertTrue($this->repository->delete($curve));

        $this->expectException(GraphCurveNotFoundException::class);
        $this->repository->getById($curve->id());
    }

    public function testTheDefaultCurveIsNotDeletedEvenWhenReadBeforeItBecameIt(): void
    {
        $curve = $this->curve("{$this->tag}-rta");
        $this->repository->add($curve);
        $this->repository->makeDefault($curve->id());

        self::assertFalse($this->repository->delete($curve));
        self::assertTrue($this->repository->getById($curve->id())->isDefault);
    }

    public function testItFindsTheCurvesAmongIds(): void
    {
        $first = $this->curve("{$this->tag}-a");
        $second = $this->curve("{$this->tag}-b");
        $this->repository->add($first);
        $this->repository->add($second);

        $found = $this->repository->findByIds(new Collection([$second->id(), new GraphCurveId(999_999_999), $first->id()], GraphCurveId::class));

        $ids = array_map(static fn (GraphCurve $curve): int => $curve->id()->value, $found->toArray());
        sort($ids);
        self::assertSame([$first->id()->value, $second->id()->value], $ids);
        self::assertCount(0, $this->repository->findByIds(new Collection([], GraphCurveId::class)));
    }

    public function testItFiltersOnTheNameOrTheMetricName(): void
    {
        $this->repository->add($this->curve("{$this->tag}-traffic in", metricName: "{$this->tag}_in"));
        $this->repository->add($this->curve("{$this->tag}-cpu", metricName: "{$this->tag}_traffic"));
        $this->repository->add($this->curve("{$this->tag}-load", metricName: "{$this->tag}_load"));

        self::assertSame(
            ["{$this->tag}-cpu", "{$this->tag}-traffic in"],
            $this->names((new GraphCurveCriteria())->withNameOrMetricName('TRAFFIC')->withName($this->tag)),
        );
        self::assertSame(["{$this->tag}-traffic in"], $this->names((new GraphCurveCriteria())->withName("{$this->tag}-traffic")));
        self::assertSame(["{$this->tag}-cpu"], $this->names((new GraphCurveCriteria())->withMetricName("{$this->tag}_traffic")));
    }

    public function testTheLikeWildcardsOfAFilterAreMatchedLiterally(): void
    {
        $this->repository->add($this->curve("{$this->tag}-50%_cpu"));
        $this->repository->add($this->curve("{$this->tag}-500-cpu"));

        self::assertSame(["{$this->tag}-50%_cpu"], $this->names((new GraphCurveCriteria())->withName("{$this->tag}-50%_")));
    }

    public function testItSortsByTheRequestedFieldThenById(): void
    {
        $this->repository->add($this->curve("{$this->tag}-b", metricName: 'm2', order: new CurveOrder(1)));
        $this->repository->add($this->curve("{$this->tag}-a", metricName: 'm3', order: new CurveOrder(2)));
        $this->repository->add($this->curve("{$this->tag}-c", metricName: 'm1'));

        $criteria = (new GraphCurveCriteria())->withName($this->tag);

        self::assertSame(["{$this->tag}-a", "{$this->tag}-b", "{$this->tag}-c"], $this->names($criteria->withSort('name', SortDirectionEnum::ASC)));
        self::assertSame(["{$this->tag}-a", "{$this->tag}-b", "{$this->tag}-c"], $this->names($criteria->withSort('metric_name', SortDirectionEnum::DESC)));
        self::assertSame(["{$this->tag}-a", "{$this->tag}-b", "{$this->tag}-c"], $this->names($criteria->withSort('order', SortDirectionEnum::DESC)));
    }

    public function testItPaginatesAndCountsAcrossPages(): void
    {
        foreach (['A', 'B', 'C'] as $suffix) {
            $this->repository->add($this->curve("{$this->tag}-{$suffix}"));
        }

        $page = $this->repository->findAll(
            (new GraphCurveCriteria())->withName($this->tag)->withSort('name', SortDirectionEnum::ASC)->withPagination(new Pagination(2, 1))
        );

        self::assertInstanceOf(Paginator::class, $page);
        self::assertSame(3, $page->getTotalItems());
        self::assertSame(["{$this->tag}-B"], $this->namesOf($page));
    }

    public function testANameOrAMetricIsUsedWithinItsScopeOnly(): void
    {
        $global = $this->curve("{$this->tag}-rta", metricName: "{$this->tag}_rta");
        $scoped = $this->curve("{$this->tag}-pl", metricName: "{$this->tag}_pl", service: $this->pair(10, 20));
        $this->repository->add($global);
        $this->repository->add($scoped);

        self::assertTrue($this->repository->isNameUsed(new GraphCurveName(mb_strtoupper("{$this->tag}-rta")), null));
        self::assertFalse($this->repository->isNameUsed(new GraphCurveName("{$this->tag}-rta"), $this->pair(10, 20)));
        self::assertFalse($this->repository->isNameUsed(new GraphCurveName("{$this->tag}-rta"), null, $global->id()));
        self::assertTrue($this->repository->isNameUsed(new GraphCurveName("{$this->tag}-pl"), $this->pair(10, 20)));
        self::assertFalse($this->repository->isNameUsed(new GraphCurveName("{$this->tag}-pl"), $this->pair(10, 21)));
        self::assertFalse($this->repository->isNameUsed(new GraphCurveName("{$this->tag}-pl"), $this->pair(11, 20)));
        self::assertFalse($this->repository->isNameUsed(new GraphCurveName("{$this->tag}-pl"), null));

        self::assertTrue($this->repository->isMetricNameUsed(new GraphCurveMetricName("{$this->tag}_RTA"), null));
        self::assertFalse($this->repository->isMetricNameUsed(new GraphCurveMetricName("{$this->tag}_rta"), null, $global->id()));
        self::assertTrue($this->repository->isMetricNameUsed(new GraphCurveMetricName("{$this->tag}_pl"), $this->pair(10, 20)));
        self::assertFalse($this->repository->isMetricNameUsed(new GraphCurveMetricName("{$this->tag}_pl"), null));
    }

    public function testItReadsARowLegacyStored(): void
    {
        $this->connection->insert(DbalGraphCurveRepository::TABLE_NAME, [
            'name' => "{$this->tag}-legacy &#39;quoted&#39;",
            'ds_name' => 'legacy',
            'ds_color_line_mode' => '0',
            'ds_color_line' => '#ABC',
            'ds_filled' => '1',
            'ds_transparency' => 'none',
            'ds_order' => 0,
        ]);

        $curve = $this->repository->getById(new GraphCurveId((int) $this->connection->lastInsertId()));

        self::assertSame("{$this->tag}-legacy 'quoted'", $curve->name->value);
        self::assertSame(CurveColorModeEnum::Manual, $curve->lineColor->mode);
        self::assertSame('#AABBCC', $curve->lineColor->color?->value);
        self::assertSame('#AABBCC', $curve->drawnAreaColor()?->value);
        self::assertSame(80, $curve->transparency->value);
        self::assertNull($curve->order);
        self::assertFalse($curve->legendValues->average);
    }

    public function testALegacyRowWithoutTransparencyReadsTheDefaultTheGraphsDraw(): void
    {
        $this->connection->insert(DbalGraphCurveRepository::TABLE_NAME, ['name' => "{$this->tag}-legacy", 'ds_name' => 'legacy', 'ds_transparency' => '0']);

        self::assertSame(80, $this->repository->getById(new GraphCurveId((int) $this->connection->lastInsertId()))->transparency->value);
    }

    public function testALegacyRowWithAMetricNameTheGraphsCannotReadIsStillListed(): void
    {
        $this->connection->insert(DbalGraphCurveRepository::TABLE_NAME, ['name' => "{$this->tag}-legacy", 'ds_name' => 'disk[1']);

        self::assertSame('disk[1', $this->repository->getById(new GraphCurveId((int) $this->connection->lastInsertId()))->metricName->value);
    }

    private function curve(
        string $name,
        ?string $metricName = null,
        ?HostServicePair $service = null,
        ?GraphCurveLegend $legend = null,
        CurveLineColor $lineColor = new CurveLineColor(CurveColorModeEnum::Random, null),
        bool $isFilled = false,
        ?HexColor $areaColor = null,
        Transparency $transparency = new Transparency(80),
        bool $isInverted = false,
        bool $isStacked = false,
        ?CurveOrder $order = null,
        LegendValues $legendValues = new LegendValues(false, false, true),
        bool $roundMinMax = false,
        bool $isDefault = false,
        ?GraphCurveComment $comment = null,
    ): GraphCurve {
        return new GraphCurve(
            id: null,
            name: new GraphCurveName($name),
            metricName: new GraphCurveMetricName($metricName ?? $name),
            service: $service,
            legend: $legend,
            lineColor: $lineColor,
            isFilled: $isFilled,
            areaColor: $areaColor,
            transparency: $transparency,
            isInverted: $isInverted,
            isStacked: $isStacked,
            order: $order,
            legendValues: $legendValues,
            roundMinMax: $roundMinMax,
            isDefault: $isDefault,
            comment: $comment,
        );
    }

    private function pair(int $hostId, int $serviceId): HostServicePair
    {
        return new HostServicePair(new HostId($hostId), new ServiceId($serviceId));
    }

    /**
     * @return list<string>
     */
    private function names(GraphCurveCriteria $criteria): array
    {
        return $this->namesOf($this->repository->findAll($criteria));
    }

    /**
     * @param iterable<GraphCurve> $curves
     *
     * @return list<string>
     */
    private function namesOf(iterable $curves): array
    {
        $names = [];
        foreach ($curves as $curve) {
            $names[] = $curve->name->value;
        }

        return $names;
    }

    /**
     * @return list<int>
     */
    private function defaultIds(): array
    {
        /** @var list<int|string> $ids */
        $ids = $this->connection->fetchFirstColumn('SELECT compo_id FROM ' . DbalGraphCurveRepository::TABLE_NAME . " WHERE default_tpl1 = '1' ORDER BY compo_id");

        return array_map(intval(...), $ids);
    }

    /**
     * @param list<string> $columns
     *
     * @return array<string, mixed>
     */
    private function storedColumns(int $id, array $columns): array
    {
        $row = $this->connection->createQueryBuilder()
            ->select(...$columns)
            ->from(DbalGraphCurveRepository::TABLE_NAME)
            ->where('compo_id = :id')
            ->setParameter('id', $id)
            ->executeQuery()
            ->fetchAssociative();
        self::assertIsArray($row);

        return $row;
    }
}
