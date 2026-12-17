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

use App\MonitoringConfiguration\Domain\Exception\DefaultGraphTemplateCanNotBeDeletedException;
use App\MonitoringConfiguration\Domain\Exception\GraphTemplateNotFoundException;
use App\MonitoringConfiguration\Domain\Repository\GraphTemplateRepository;
use App\Shared\Application\Command\AsCommandHandler;

#[AsCommandHandler]
final readonly class DeleteGraphTemplateCommandHandler
{
    public function __construct(
        private GraphTemplateRepository $repository,
    ) {
    }

    /**
     * @throws GraphTemplateNotFoundException
     * @throws DefaultGraphTemplateCanNotBeDeletedException
     */
    public function __invoke(DeleteGraphTemplateCommand $command): void
    {
        $template = $this->repository->getById($command->id);
        if ($template->isDefault) {
            throw new DefaultGraphTemplateCanNotBeDeletedException($template->id()->value);
        }

        if (! $this->repository->delete($template)) {
            // changed since it was read: deleted meanwhile (not found), or made the default
            $this->repository->getById($command->id);

            throw new DefaultGraphTemplateCanNotBeDeletedException($template->id()->value);
        }
    }
}
