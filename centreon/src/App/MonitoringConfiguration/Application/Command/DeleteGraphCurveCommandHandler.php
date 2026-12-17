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

use App\MonitoringConfiguration\Domain\Exception\DefaultGraphCurveCanNotBeDeletedException;
use App\MonitoringConfiguration\Domain\Exception\GraphCurveNotFoundException;
use App\MonitoringConfiguration\Domain\Repository\GraphCurveRepository;
use App\Shared\Application\Command\AsCommandHandler;

#[AsCommandHandler]
final readonly class DeleteGraphCurveCommandHandler
{
    public function __construct(
        private GraphCurveRepository $repository,
    ) {
    }

    /**
     * @throws GraphCurveNotFoundException
     * @throws DefaultGraphCurveCanNotBeDeletedException
     */
    public function __invoke(DeleteGraphCurveCommand $command): void
    {
        $curve = $this->repository->getById($command->id);
        if ($curve->isDefault) {
            throw new DefaultGraphCurveCanNotBeDeletedException($curve->id()->value);
        }

        if (! $this->repository->delete($curve)) {
            // Changed since it was read: either deleted, which getById() reports, or made the default.
            $this->repository->getById($command->id);

            throw new DefaultGraphCurveCanNotBeDeletedException($curve->id()->value);
        }
    }
}
