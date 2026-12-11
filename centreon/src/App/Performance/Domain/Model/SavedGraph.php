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

namespace App\Performance\Domain\Model;

use App\Performance\Domain\Repository\Criteria\MetricCatalogCriteria;
use Webmozart\Assert\Assert;

/**
 * A chart a user kept to open again: the metrics it draws, in their order, the period it shows, and how it draws
 * them. It belongs to the user who saved it and to nobody else.
 *
 * The period is either relative, such as the last 24 hours, and moves with time, or a fixed range of dates: never
 * both. With neither, the graph opens on the default period.
 *
 * Only metric ids are kept: what each one is, and whether its owner may still see it, is looked up again every
 * time the graph is opened.
 */
final readonly class SavedGraph
{
    public const MAX_NAME_LENGTH = 255;

    /** Saved graphs are personal bookmarks: a bound keeps one account from filling the table. */
    public const MAX_PER_OWNER = 200;

    /** The id of a relative period of the page, such as "last_24_h". */
    public const TIME_PERIOD_PATTERN = '/^[a-z0-9_]{1,32}$/';

    /**
     * @param list<int> $metricIds
     * @param ?TimeWindow $customPeriod a fixed range of dates, for a graph saved on a custom or zoomed period
     */
    public function __construct(
        public ?int $id,
        public int $ownerId,
        public string $name,
        public array $metricIds,
        public ?string $timePeriod,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $updatedAt,
        public ?GraphDisplay $display = null,
        public ?TimeWindow $customPeriod = null,
    ) {
        Assert::nullOrPositiveInteger($id);
        Assert::positiveInteger($ownerId);
        Assert::stringNotEmpty(trim($name), 'The name of a saved graph cannot be empty.');
        Assert::same($name, trim($name), 'The name of a saved graph cannot start or end with spaces.');
        Assert::maxLength($name, self::MAX_NAME_LENGTH);
        Assert::isList($metricIds);
        Assert::notEmpty($metricIds, 'A saved graph draws at least one metric.');
        Assert::maxCount($metricIds, MetricCatalogCriteria::MAX_IDS_PER_FILTER);
        Assert::allPositiveInteger($metricIds);
        Assert::uniqueValues($metricIds);
        Assert::nullOrRegex($timePeriod, self::TIME_PERIOD_PATTERN);
        Assert::greaterThanEq(
            $updatedAt->getTimestamp(),
            $createdAt->getTimestamp(),
            'A saved graph cannot be updated before it was created.',
        );
        Assert::false(
            $timePeriod !== null && $customPeriod instanceof TimeWindow,
            'A saved graph shows a relative period or a range of dates, not both.',
        );
        if ($display instanceof GraphDisplay) {
            Assert::allInArray($display->metricIds(), $metricIds, 'A saved graph only says how its own metrics are drawn.');
        }
    }

    /**
     * A graph not stored yet: no id, and created and updated at the same instant.
     *
     * @param list<int> $metricIds
     */
    public static function create(
        int $ownerId,
        string $name,
        array $metricIds,
        ?string $timePeriod,
        ?GraphDisplay $display,
        \DateTimeImmutable $now,
        ?TimeWindow $customPeriod = null,
    ): self {
        return new self(null, $ownerId, $name, $metricIds, $timePeriod, $now, $now, $display, $customPeriod);
    }

    /**
     * The graph once stored, with the id the storage gave it.
     */
    public function withId(int $id): self
    {
        Assert::null($this->id, 'A saved graph keeps the id it was stored with.');

        return new self(
            $id,
            $this->ownerId,
            $this->name,
            $this->metricIds,
            $this->timePeriod,
            $this->createdAt,
            $this->updatedAt,
            $this->display,
            $this->customPeriod,
        );
    }

    /**
     * The graph changed by its owner: its id, owner and creation date are kept. The ways of drawing metrics the graph
     * no longer has are dropped with them.
     *
     * @param list<int> $metricIds
     */
    public function change(
        string $name,
        array $metricIds,
        ?string $timePeriod,
        ?GraphDisplay $display,
        \DateTimeImmutable $now,
        ?TimeWindow $customPeriod = null,
    ): self {
        return new self(
            $this->id,
            $this->ownerId,
            $name,
            $metricIds,
            $timePeriod,
            $this->createdAt,
            $now,
            $display?->keepingSeriesOf($metricIds),
            $customPeriod,
        );
    }
}
