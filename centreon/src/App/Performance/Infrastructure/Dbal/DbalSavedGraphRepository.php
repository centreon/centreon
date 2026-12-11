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

use App\Performance\Domain\Exception\SavedGraphLimitReachedException;
use App\Performance\Domain\Exception\SavedGraphNameAlreadyUsedException;
use App\Performance\Domain\Exception\UnreadableSavedGraphException;
use App\Performance\Domain\Model\GraphDisplay;
use App\Performance\Domain\Model\SavedGraph;
use App\Performance\Domain\Model\SeriesDisplay;
use App\Performance\Domain\Repository\OwnedSavedGraphs;
use App\Performance\Domain\Repository\SavedGraphRepository;
use App\Shared\Infrastructure\TransformerInterface;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Webmozart\Assert\Assert;

/**
 * Saved graphs in the performance_saved_graph table of the configuration database, with the metric ids and the
 * display as JSON.
 *
 * Every query filters on the owner, so that no id, guessed or not, reaches another user's graph. A row that cannot
 * be read is reported to the caller, never dropped silently; nothing is logged here, the caller logs it.
 */
final readonly class DbalSavedGraphRepository implements SavedGraphRepository
{
    private const TABLE = 'performance_saved_graph';
    private const COLUMNS = 'id, contact_id, name, metric_ids, time_period, period_start, period_end, display, created_at, updated_at';

    /**
     * @param TransformerInterface<array<string, mixed>, SavedGraph> $transformer
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
        #[Autowire(service: SavedGraphTransformer::class)]
        private TransformerInterface $transformer,
    ) {
    }

    public function findOwnedBy(int $ownerId): OwnedSavedGraphs
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT ' . self::COLUMNS . ' FROM ' . self::TABLE . ' WHERE contact_id = :ownerId ORDER BY name, id',
            ['ownerId' => $ownerId],
        );

        $graphs = [];
        $unreadableIds = [];
        foreach ($rows as $row) {
            try {
                $graphs[] = $this->read($row);
            } catch (UnreadableSavedGraphException $exception) {
                $unreadableIds[] = $exception->savedGraphId;
            }
        }

        return new OwnedSavedGraphs($graphs, $unreadableIds);
    }

    public function findOneOwnedBy(int $id, int $ownerId): ?SavedGraph
    {
        $row = $this->connection->fetchAssociative(
            'SELECT ' . self::COLUMNS . ' FROM ' . self::TABLE . ' WHERE id = :id AND contact_id = :ownerId',
            ['id' => $id, 'ownerId' => $ownerId],
        );

        return $row === false ? null : $this->read($row);
    }

    public function isOwnedBy(int $id, int $ownerId): bool
    {
        return $this->connection->fetchOne(
            'SELECT 1 FROM ' . self::TABLE . ' WHERE id = :id AND contact_id = :ownerId',
            ['id' => $id, 'ownerId' => $ownerId],
        ) !== false;
    }

    public function add(SavedGraph $graph): SavedGraph
    {
        // No command bus runs this write, so the repository owns the transaction the count and the insert share.
        return $this->connection->transactional(function () use ($graph): SavedGraph {
            // Locks the owner's contact row: their other saves wait until this one is counted and inserted. Locking
            // their graph rows alone would not serialise the first saves of an owner who has none yet.
            $this->connection->executeQuery(
                'SELECT contact_id FROM contact WHERE contact_id = :ownerId FOR UPDATE',
                ['ownerId' => $graph->ownerId],
            );
            // a locking read: it counts the committed rows, whatever the snapshot of the transaction
            $count = $this->connection->fetchOne(
                'SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE contact_id = :ownerId FOR UPDATE',
                ['ownerId' => $graph->ownerId],
            );
            Assert::numeric($count);
            if ((int) $count >= SavedGraph::MAX_PER_OWNER) {
                throw new SavedGraphLimitReachedException();
            }

            return $this->insert($graph);
        });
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

    public function deleteOwnedBy(int $id, int $ownerId): void
    {
        $this->connection->delete(self::TABLE, ['id' => $id, 'contact_id' => $ownerId]);
    }

    private function insert(SavedGraph $graph): SavedGraph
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
     * Whatever makes a row unreadable (bad JSON, a broken invariant, an unknown enum value) becomes one exception that
     * names the graph.
     *
     * @param array<string, mixed> $row
     *
     * @throws UnreadableSavedGraphException
     */
    private function read(array $row): SavedGraph
    {
        try {
            return $this->transformer->transform($row);
        } catch (\JsonException|\InvalidArgumentException|\ValueError $exception) {
            throw new UnreadableSavedGraphException(
                is_numeric($row['id'] ?? null) ? (int) $row['id'] : 0,
                $exception,
            );
        }
    }
}
