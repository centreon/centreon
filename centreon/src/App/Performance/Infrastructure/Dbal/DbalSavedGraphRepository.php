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

namespace App\Performance\Infrastructure\Dbal;

use App\Performance\Domain\Exception\SavedGraphNameAlreadyUsedException;
use App\Performance\Domain\Model\CurveInterpolationEnum;
use App\Performance\Domain\Model\DisplayTypeEnum;
use App\Performance\Domain\Model\GraphDisplay;
use App\Performance\Domain\Model\SamplingAggregationEnum;
use App\Performance\Domain\Model\SamplingIntervalEnum;
use App\Performance\Domain\Model\SavedGraph;
use App\Performance\Domain\Model\SeriesDisplay;
use App\Performance\Domain\Model\TimeWindow;
use App\Performance\Domain\Repository\SavedGraphRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Webmozart\Assert\Assert;

/**
 * Every query filters on the owner, so that no id, guessed or not, reaches another user's graph.
 *
 * The display of a graph is only how it is drawn: a stored display that cannot be read any more is logged and
 * dropped, so that the graph still opens, drawn the default way, instead of failing for good.
 */
final readonly class DbalSavedGraphRepository implements SavedGraphRepository
{
    private const TABLE = 'performance_saved_graph';
    private const COLUMNS = 'id, contact_id, name, metric_ids, time_period, period_start, period_end, display, created_at, updated_at';

    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
        private LoggerInterface $logger,
    ) {
    }

    public function findOwnedBy(int $ownerId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT ' . self::COLUMNS . ' FROM ' . self::TABLE . ' WHERE contact_id = :ownerId ORDER BY name, id',
            ['ownerId' => $ownerId],
        );

        return array_map($this->createSavedGraph(...), $rows);
    }

    public function findOneOwnedBy(int $id, int $ownerId): ?SavedGraph
    {
        $row = $this->connection->fetchAssociative(
            'SELECT ' . self::COLUMNS . ' FROM ' . self::TABLE . ' WHERE id = :id AND contact_id = :ownerId',
            ['id' => $id, 'ownerId' => $ownerId],
        );

        return $row === false ? null : $this->createSavedGraph($row);
    }

    public function countOwnedBy(int $ownerId): int
    {
        $count = $this->connection->fetchOne(
            'SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE contact_id = :ownerId',
            ['ownerId' => $ownerId],
        );
        Assert::numeric($count);

        return (int) $count;
    }

    public function add(SavedGraph $graph): SavedGraph
    {
        try {
            $this->connection->insert(self::TABLE, [
                'contact_id' => $graph->ownerId,
                'name' => $graph->name,
                'metric_ids' => $this->encodeMetricIds($graph->metricIds),
                'time_period' => $graph->timePeriod,
                'period_start' => $graph->customPeriod?->start->getTimestamp(),
                'period_end' => $graph->customPeriod?->end->getTimestamp(),
                'display' => $this->encodeDisplay($graph->display),
                'created_at' => $graph->createdAt->getTimestamp(),
                'updated_at' => $graph->updatedAt->getTimestamp(),
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            throw new SavedGraphNameAlreadyUsedException($graph->name, $exception);
        }

        $id = $this->connection->lastInsertId();
        Assert::numeric($id);

        return $graph->withId((int) $id);
    }

    public function update(SavedGraph $graph): void
    {
        Assert::notNull($graph->id, 'Only a stored graph can be updated.');

        try {
            $this->connection->update(
                self::TABLE,
                [
                    'name' => $graph->name,
                    'metric_ids' => $this->encodeMetricIds($graph->metricIds),
                    'time_period' => $graph->timePeriod,
                    'period_start' => $graph->customPeriod?->start->getTimestamp(),
                    'period_end' => $graph->customPeriod?->end->getTimestamp(),
                    'display' => $this->encodeDisplay($graph->display),
                    'updated_at' => $graph->updatedAt->getTimestamp(),
                ],
                ['id' => $graph->id, 'contact_id' => $graph->ownerId],
            );
        } catch (UniqueConstraintViolationException $exception) {
            throw new SavedGraphNameAlreadyUsedException($graph->name, $exception);
        }
    }

    public function delete(SavedGraph $graph): void
    {
        Assert::notNull($graph->id, 'Only a stored graph can be deleted.');

        $this->connection->delete(self::TABLE, ['id' => $graph->id, 'contact_id' => $graph->ownerId]);
    }

    /**
     * @param list<int> $metricIds
     */
    private function encodeMetricIds(array $metricIds): string
    {
        return json_encode($metricIds, JSON_THROW_ON_ERROR);
    }

    private function encodeDisplay(?GraphDisplay $display): ?string
    {
        if (! $display instanceof GraphDisplay) {
            return null;
        }

        return json_encode([
            'interval' => $display->interval->value,
            'bar_interval' => $display->barInterval->value,
            'aggregation' => $display->aggregation->value,
            'type' => $display->type->value,
            'curve' => $display->curve->value,
            'series' => array_map(
                static fn (SeriesDisplay $series): array => [
                    'metric_id' => $series->metricId,
                    'type' => $series->type->value,
                    'curve' => $series->curve->value,
                ],
                $display->series,
            ),
            'show_thresholds' => $display->showThresholds,
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<int> $metricIds
     */
    private function decodeDisplay(?string $json, int $graphId, array $metricIds): ?GraphDisplay
    {
        if ($json === null) {
            return null;
        }

        try {
            $stored = json_decode($json, true, 4, JSON_THROW_ON_ERROR);
            Assert::isArray($stored);
            Assert::isList($stored['series'] ?? null);
            Assert::string($stored['interval'] ?? null);
            Assert::string($stored['aggregation'] ?? null);
            Assert::string($stored['type'] ?? null);
            Assert::string($stored['curve'] ?? null);
            // displays stored before bars had an interval of their own
            $barInterval = $stored['bar_interval'] ?? SamplingIntervalEnum::Auto->value;
            Assert::string($barInterval);
            // and before thresholds were kept
            $showThresholds = $stored['show_thresholds'] ?? false;
            Assert::boolean($showThresholds);

            $series = [];
            foreach ($stored['series'] as $oneSeries) {
                Assert::isArray($oneSeries);
                Assert::integer($oneSeries['metric_id'] ?? null);
                Assert::string($oneSeries['type'] ?? null);
                Assert::string($oneSeries['curve'] ?? null);
                $series[] = new SeriesDisplay(
                    $oneSeries['metric_id'],
                    DisplayTypeEnum::from($oneSeries['type']),
                    CurveInterpolationEnum::from($oneSeries['curve']),
                );
            }

            $display = new GraphDisplay(
                SamplingIntervalEnum::from($stored['interval']),
                SamplingIntervalEnum::from($barInterval),
                SamplingAggregationEnum::from($stored['aggregation']),
                DisplayTypeEnum::from($stored['type']),
                CurveInterpolationEnum::from($stored['curve']),
                $series,
                $showThresholds,
            );

            return $display->keepingSeriesOf($metricIds);
        } catch (\JsonException|\InvalidArgumentException|\ValueError $exception) {
            $this->logger->warning('The display of a saved graph cannot be read: it is drawn the default way', [
                'saved_graph_id' => $graphId,
                'exception' => $exception,
            ]);

            return null;
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private function createSavedGraph(array $row): SavedGraph
    {
        Assert::numeric($row['id']);
        Assert::numeric($row['contact_id']);
        Assert::string($row['name']);
        Assert::string($row['metric_ids']);
        Assert::nullOrString($row['time_period']);
        Assert::nullOrNumeric($row['period_start']);
        Assert::nullOrNumeric($row['period_end']);
        Assert::nullOrString($row['display']);
        Assert::numeric($row['created_at']);
        Assert::numeric($row['updated_at']);

        $metricIds = json_decode($row['metric_ids'], true, 2, JSON_THROW_ON_ERROR);
        Assert::isList($metricIds);
        Assert::allInteger($metricIds);

        $id = (int) $row['id'];

        return new SavedGraph(
            id: $id,
            ownerId: (int) $row['contact_id'],
            name: $row['name'],
            metricIds: $metricIds,
            timePeriod: $row['time_period'],
            createdAt: new \DateTimeImmutable('@' . $row['created_at']),
            updatedAt: new \DateTimeImmutable('@' . $row['updated_at']),
            display: $this->decodeDisplay($row['display'], $id, $metricIds),
            customPeriod: $this->decodeCustomPeriod($row['period_start'], $row['period_end'], $row['time_period'], $id),
        );
    }

    /**
     * The range of dates the graph shows. One that cannot be shown, or that comes with a relative period, is
     * dropped: the graph then opens on its relative period, or on the default one.
     */
    private function decodeCustomPeriod(mixed $start, mixed $end, ?string $timePeriod, int $graphId): ?TimeWindow
    {
        if ($start === null && $end === null) {
            return null;
        }

        try {
            Assert::numeric($start);
            Assert::numeric($end);
            Assert::null($timePeriod, 'A saved graph shows a relative period or a range of dates, not both.');

            return new TimeWindow(
                new \DateTimeImmutable('@' . (int) $start),
                new \DateTimeImmutable('@' . (int) $end),
            );
        } catch (\InvalidArgumentException $exception) {
            $this->logger->warning('The range of dates of a saved graph cannot be read: it is not shown', [
                'saved_graph_id' => $graphId,
                'exception' => $exception,
            ]);

            return null;
        }
    }
}
