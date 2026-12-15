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

namespace App\MonitoringConfiguration\Application\Service;

use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveId;
use App\MonitoringConfiguration\Domain\Repository\GraphCurveRepository;

/**
 * Keeps a single default curve: the current one withdraws in the same transaction as another becomes the default.
 */
final readonly class GraphCurveDefaultSwitcher
{
    public function __construct(
        private GraphCurveRepository $repository,
    ) {
    }

    /**
     * Withdraws every current default but the given curve, which is about to become, or already is, the default.
     */
    public function withdrawCurrentDefaults(?GraphCurveId $newDefaultId = null): void
    {
        foreach ($this->repository->findDefaultsForUpdate() as $currentDefault) {
            if ($newDefaultId instanceof GraphCurveId && $currentDefault->id()->value === $newDefaultId->value) {
                continue;
            }

            $this->repository->update($currentDefault->withdrawDefault());
        }
    }
}
