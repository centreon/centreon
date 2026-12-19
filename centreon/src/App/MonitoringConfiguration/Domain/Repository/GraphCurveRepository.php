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

namespace App\MonitoringConfiguration\Domain\Repository;

use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurve;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveMetricName;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveName;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Exception\GraphCurveNotFoundException;
use App\MonitoringConfiguration\Domain\Repository\Criteria\GraphCurveCriteria;
use App\Shared\Domain\Collection;

interface GraphCurveRepository
{
    /**
     * @throws GraphCurveNotFoundException
     */
    public function getById(GraphCurveId $id): GraphCurve;

    /**
     * The curves among the given ids, in no particular order; an unknown id is left out.
     *
     * @param Collection<GraphCurveId> $ids
     *
     * @return Collection<GraphCurve>
     */
    public function findByIds(Collection $ids): Collection;

    /**
     * Ordered by the criteria's sort, then by id; only the page its pagination asks for, if any.
     *
     * @return \IteratorAggregate<int, GraphCurve>&\Countable
     */
    public function findAll(GraphCurveCriteria $criteria): \IteratorAggregate&\Countable;

    /**
     * Withdraws every current default, before a new curve is stored as the default. Concurrent changes of the
     * default wait for one another, so that a single one is kept.
     */
    public function withdrawDefault(): void;

    /**
     * Makes a stored curve the default in place of every current one, and clears its legend, in a single change.
     * Concurrent changes of the default wait for one another.
     *
     * @throws GraphCurveNotFoundException
     */
    public function makeDefault(GraphCurveId $id): void;

    /**
     * Whether another curve of that scope (global when $service is null) has this name, compared as the database
     * collation does.
     */
    public function isNameUsed(GraphCurveName $name, ?HostServicePair $service, ?GraphCurveId $excludingId = null): bool;

    /**
     * Whether another curve of that scope (global when $service is null) styles this metric, compared as the
     * database collation does.
     */
    public function isMetricNameUsed(GraphCurveMetricName $metricName, ?HostServicePair $service, ?GraphCurveId $excludingId = null): bool;

    /**
     * Stores a new curve and gives it its id. The settings legacy graphs still read but the API no longer exposes
     * take their legacy defaults.
     */
    public function add(GraphCurve $curve): void;

    /**
     * Stores the copy of a curve and gives it its id. The settings the API no longer exposes are copied from the
     * original.
     */
    public function addCopy(GraphCurve $copy, GraphCurveId $originalId): void;

    /**
     * Writes the exposed settings of a stored curve that changed; the others are left as they are, so that a value
     * legacy stored in a form the API cannot express survives the edit of another setting. The default flag is left
     * as stored, as it may have changed since the curve was read: see {@see makeDefault()}. The default curve keeps
     * no legend.
     *
     * @throws GraphCurveNotFoundException
     */
    public function update(GraphCurve $curve): void;

    /**
     * Deletes a curve unless it is the default one, checked as it is deleted.
     *
     * @return bool whether it was deleted
     */
    public function delete(GraphCurve $curve): bool;
}
