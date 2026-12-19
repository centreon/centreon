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

namespace App\MonitoringConfiguration\Application\Command;

use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurve;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveName;
use App\MonitoringConfiguration\Domain\Exception\GraphCurveNotFoundException;
use App\MonitoringConfiguration\Domain\Repository\GraphCurveRepository;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Collection;

#[AsCommandHandler]
final readonly class DuplicateGraphCurvesCommandHandler
{
    public function __construct(
        private GraphCurveRepository $repository,
    ) {
    }

    /**
     * Each copy is named after its original with the first free "_<n>" suffix of the original's scope, as legacy
     * does, and is never the default.
     */
    public function __invoke(DuplicateGraphCurvesCommand $command): DuplicatedGraphCurves
    {
        $requestedIds = [];
        foreach ($command->ids as $id) {
            $requestedIds[$id->value] = $id;
        }

        $originals = [];
        foreach ($this->repository->findByIds(new Collection(array_values($requestedIds), GraphCurveId::class)) as $curve) {
            $originals[$curve->id()->value] = $curve;
        }

        $copies = [];
        $missingIds = [];
        $nameTooLongIds = [];
        foreach (array_keys($requestedIds) as $id) {
            $original = $originals[$id] ?? null;
            if (! $original instanceof GraphCurve) {
                $missingIds[] = $id;

                continue;
            }

            $names = $this->findFreeNames($original, $command->copiesPerCurve);
            if ($names === null) {
                $nameTooLongIds[] = $id;

                continue;
            }

            try {
                foreach ($names as $name) {
                    $copy = $original->duplicate($name);
                    $this->repository->addCopy($copy, $original->id());
                    $copies[] = $copy;
                }
            } catch (GraphCurveNotFoundException) {
                // deleted since it was read: the first copy reads it, and then holds it until the end
                $missingIds[] = $id;
            }
        }

        return new DuplicatedGraphCurves(new Collection($copies, GraphCurve::class), $missingIds, $nameTooLongIds);
    }

    /**
     * @return ?list<GraphCurveName> null when a free name would exceed the maximum length
     */
    private function findFreeNames(GraphCurve $original, int $count): ?array
    {
        $names = [];
        for ($copyNumber = 1; count($names) < $count; $copyNumber++) {
            $candidate = GraphCurveName::copyName($original->name, $copyNumber);
            if (mb_strlen($candidate) > GraphCurveName::MAX_LENGTH) {
                return null;
            }

            $name = new GraphCurveName($candidate);
            if (! $this->repository->isNameUsed($name, $original->service)) {
                $names[] = $name;
            }
        }

        return $names;
    }
}
