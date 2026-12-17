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

use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplate;
use App\MonitoringConfiguration\Domain\Exception\GraphTemplateAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Repository\GraphTemplateRepository;
use App\Shared\Application\Command\AsCommandHandler;

#[AsCommandHandler]
final readonly class CreateGraphTemplateCommandHandler
{
    public function __construct(
        private GraphTemplateRepository $repository,
    ) {
    }

    /**
     * @throws GraphTemplateAlreadyExistsException
     */
    public function __invoke(CreateGraphTemplateCommand $command): GraphTemplate
    {
        if ($this->repository->isNameUsed($command->name)) {
            throw GraphTemplateAlreadyExistsException::withName($command->name->value);
        }

        $template = new GraphTemplate(
            id: null,
            name: $command->name,
            base: $command->base,
            minimumValue: $command->minimumValue,
            isDefault: $command->isDefault,
            comment: $command->comment,
        );

        if ($template->isDefault) {
            $this->repository->withdrawDefault();
        }

        $this->repository->add($template);

        return $template;
    }
}
