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
            transparency: new Transparency(0),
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
        )->makeDefault();
        $this->repository->update($updated);

        self::assertEquals($updated, $this->repository->getById($curve->id()));
        self::assertSame(
            ['ds_tickness' => 3, 'ds_jumpline' => '2', 'ds_color_area_warn' => '#FD9B27', 'default_tpl1' => '1'],
            $this->storedColumns($curve->id()->value, ['ds_tickness', 'ds_jumpline', 'ds_color_area_warn', 'default_tpl1']),
        );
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

        $this->repository->delete($curve);

        $this->expectException(GraphCurveNotFoundException::class);
        $this->repository->getById($curve->id());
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

    public function testItFindsTheDefaultCurves(): void
    {
        $defaultIds = array_map(static fn (GraphCurve $curve): int => $curve->id()->value, $this->repository->findDefaultsForUpdate()->toArray());
        $curve = $this->curve("{$this->tag}-default", isDefault: true);
        $this->repository->add($curve);

        $defaults = $this->repository->findDefaultsForUpdate();

        self::assertSame([...$defaultIds, $curve->id()->value], array_map(static fn (GraphCurve $curve): int => $curve->id()->value, $defaults->toArray()));
        foreach ($defaults as $default) {
            self::assertTrue($default->isDefault);
        }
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
        self::assertSame('#AABBCC', $curve->areaColor?->value);
        self::assertSame(80, $curve->transparency->value);
        self::assertNull($curve->order);
        self::assertFalse($curve->legendValues->average);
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
