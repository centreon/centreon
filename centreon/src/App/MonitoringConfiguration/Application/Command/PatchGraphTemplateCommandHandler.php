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
use App\MonitoringConfiguration\Domain\Exception\DefaultGraphTemplateRequiredException;
use App\MonitoringConfiguration\Domain\Exception\GraphTemplateAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\GraphTemplateNotFoundException;
use App\MonitoringConfiguration\Domain\Repository\GraphTemplateRepository;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\NoValue;

#[AsCommandHandler]
final readonly class PatchGraphTemplateCommandHandler
{
    public function __construct(
        private GraphTemplateRepository $repository,
    ) {
    }

    /**
     * @throws GraphTemplateNotFoundException
     * @throws GraphTemplateAlreadyExistsException
     * @throws DefaultGraphTemplateRequiredException
     */
    public function __invoke(PatchGraphTemplateCommand $command): GraphTemplate
    {
        $template = $this->repository->getById($command->id);

        $isDefault = NoValue::resolve($command->isDefault, $template->isDefault);
        if ($template->isDefault && ! $isDefault) {
            throw new DefaultGraphTemplateRequiredException($template->id()->value);
        }

        $updated = $template->with(
            name: $command->name,
            base: $command->base,
            minimumValue: $command->minimumValue,
            comment: $command->comment,
        );

        if (
            $updated->name->value !== $template->name->value
            && $this->repository->isNameUsed($updated->name, $template->id())
        ) {
            throw GraphTemplateAlreadyExistsException::withName($updated->name->value);
        }

        $this->repository->update($updated, $template);

        if ($isDefault && ! $template->isDefault) {
            $this->repository->makeDefault($template->id());
        }

        // Read back: the default flag may have changed since the template was read.
        return $this->repository->getById($template->id());
    }
}
