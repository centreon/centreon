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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Double;

use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurve;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveMetricName;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveName;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Exception\GraphCurveNotFoundException;
use App\MonitoringConfiguration\Domain\Repository\Criteria\GraphCurveCriteria;
use App\MonitoringConfiguration\Domain\Repository\GraphCurveRepository;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\Collection;

/**
 * Compares names case-insensitively, as the database collation does.
 */
final class FakeGraphCurveRepository implements GraphCurveRepository
{
    /** @var array<int, GraphCurve> indexed by id */
    public array $curves = [];

    /** @var array<int, int> copy id => original id */
    public array $copiedFrom = [];

    /** How many times the default was withdrawn or switched */
    public int $defaultChanges = 0;

    /** @var list<string> the writes, in call order, as "<method> <id>" */
    public array $writes = [];

    /** @var ?\Closure(GraphCurve): void run as delete() starts, to change the stored curves in the meantime */
    public ?\Closure $beforeDelete = null;

    /** @var ?\Closure(GraphCurveId): void run as addCopy() starts, with the original's id */
    public ?\Closure $beforeAddCopy = null;

    private int $nextId = 1;

    /**
     * Stores a curve as it would be read back, under the given id or the next free one.
     */
    public function store(GraphCurve $curve): GraphCurve
    {
        $this->assignId($curve);
        $this->curves[$curve->id()->value] = $curve;

        return $curve;
    }

    public function getById(GraphCurveId $id): GraphCurve
    {
        return $this->curves[$id->value] ?? throw new GraphCurveNotFoundException(['id' => $id->value]);
    }

    public function findByIds(Collection $ids): Collection
    {
        $found = [];
        foreach ($ids as $id) {
            if (isset($this->curves[$id->value])) {
                $found[] = $this->curves[$id->value];
            }
        }

        return new Collection($found, GraphCurve::class);
    }

    public function findAll(GraphCurveCriteria $criteria): \IteratorAggregate&\Countable
    {
        return new Collection(array_values($this->curves), GraphCurve::class);
    }

    public function withdrawDefault(): void
    {
        $this->defaultChanges++;
        foreach ($this->curves as $id => $curve) {
            if ($curve->isDefault) {
                $this->curves[$id] = $this->withDefaultFlag($curve, false);
            }
        }
    }

    public function makeDefault(GraphCurveId $id): void
    {
        $newDefault = $this->getById($id);
        $this->withdrawDefault();
        $this->curves[$id->value] = $this->withDefaultFlag($newDefault, true);
        $this->writes[] = 'makeDefault ' . $id->value;
    }

    public function isNameUsed(GraphCurveName $name, ?HostServicePair $service, ?GraphCurveId $excludingId = null): bool
    {
        return $this->isUsed(static fn (GraphCurve $curve): string => $curve->name->value, $name->value, $service, $excludingId);
    }

    public function isMetricNameUsed(GraphCurveMetricName $metricName, ?HostServicePair $service, ?GraphCurveId $excludingId = null): bool
    {
        return $this->isUsed(static fn (GraphCurve $curve): string => $curve->metricName->value, $metricName->value, $service, $excludingId);
    }

    public function add(GraphCurve $curve): void
    {
        $this->store($curve);
    }

    public function addCopy(GraphCurve $copy, GraphCurveId $originalId): void
    {
        if ($this->beforeAddCopy instanceof \Closure) {
            ($this->beforeAddCopy)($originalId);
        }
        $this->getById($originalId);
        $this->store($copy);
        $this->copiedFrom[$copy->id()->value] = $originalId->value;
    }

    public function update(GraphCurve $curve): void
    {
        $stored = $this->getById($curve->id());
        // the stored default flag is kept, as the database does
        $this->curves[$curve->id()->value] = $this->withDefaultFlag($curve, $stored->isDefault);
        $this->writes[] = 'update ' . $curve->id()->value;
    }

    public function delete(GraphCurve $curve): bool
    {
        if ($this->beforeDelete instanceof \Closure) {
            ($this->beforeDelete)($curve);
        }

        // as the database does: nothing deleted when the curve is gone or is now the default
        $stored = $this->curves[$curve->id()->value] ?? null;
        if (! $stored instanceof GraphCurve || $stored->isDefault) {
            return false;
        }
        unset($this->curves[$curve->id()->value]);

        return true;
    }

    /**
     * The curve as the repository stores it once the default changed, legend included.
     */
    public function withDefaultFlag(GraphCurve $curve, bool $isDefault): GraphCurve
    {
        return new GraphCurve(
            id: $curve->id(),
            name: $curve->name,
            metricName: $curve->metricName,
            service: $curve->service,
            legend: $curve->legend,
            lineColor: $curve->lineColor,
            isFilled: $curve->isFilled,
            areaColor: $curve->areaColor,
            transparency: $curve->transparency,
            isInverted: $curve->isInverted,
            isStacked: $curve->isStacked,
            order: $curve->order,
            legendValues: $curve->legendValues,
            roundMinMax: $curve->roundMinMax,
            isDefault: $isDefault,
            comment: $curve->comment,
        );
    }

    /**
     * @param \Closure(GraphCurve): string $valueOf
     */
    private function isUsed(\Closure $valueOf, string $value, ?HostServicePair $service, ?GraphCurveId $excludingId): bool
    {
        foreach ($this->curves as $id => $curve) {
            if ($excludingId instanceof GraphCurveId && $excludingId->value === $id) {
                continue;
            }
            if (HostServicePair::same($curve->service, $service) && mb_strtolower($valueOf($curve)) === mb_strtolower($value)) {
                return true;
            }
        }

        return false;
    }

    private function assignId(GraphCurve $curve): void
    {
        $reflection = new \ReflectionProperty(AggregateRoot::class, 'id');
        if ($reflection->getValue($curve) instanceof GraphCurveId) {
            $this->nextId = max($this->nextId, $curve->id()->value + 1);

            return;
        }

        $reflection->setValue($curve, new GraphCurveId($this->nextId++));
    }
}
