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
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateName;
use App\MonitoringConfiguration\Domain\Repository\GraphTemplateRepository;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Collection;

#[AsCommandHandler]
final readonly class DuplicateGraphTemplatesCommandHandler
{
    public function __construct(
        private GraphTemplateRepository $repository,
    ) {
    }

    /**
     * Each copy is named after its original with the first free "_<n>" suffix, as legacy does, and is never the
     * default.
     */
    public function __invoke(DuplicateGraphTemplatesCommand $command): DuplicatedGraphTemplates
    {
        $requestedIds = [];
        foreach ($command->ids as $id) {
            $requestedIds[$id->value] = $id;
        }

        $originals = [];
        foreach ($this->repository->findByIds(new Collection(array_values($requestedIds), GraphTemplateId::class)) as $template) {
            $originals[$template->id()->value] = $template;
        }

        $copies = [];
        $missingIds = [];
        $nameTooLongIds = [];
        $forbiddenCharacterIds = [];
        foreach (array_keys($requestedIds) as $id) {
            $original = $originals[$id] ?? null;
            if (! $original instanceof GraphTemplate) {
                $missingIds[] = $id;

                continue;
            }

            // only a name legacy stored can hold one: its copies would be refused
            if ($original->name->hasForbiddenCharacters()) {
                $forbiddenCharacterIds[] = $id;

                continue;
            }

            $names = $this->findFreeNames($original->name, $command->copiesPerTemplate);
            if ($names === null) {
                $nameTooLongIds[] = $id;

                continue;
            }

            foreach ($names as $name) {
                $copy = $original->duplicate($name);
                $this->repository->addCopy($copy, $original->id());
                $copies[] = $copy;
            }
        }

        return new DuplicatedGraphTemplates(
            new Collection($copies, GraphTemplate::class),
            $missingIds,
            $nameTooLongIds,
            $forbiddenCharacterIds,
        );
    }

    /**
     * @return ?list<GraphTemplateName> null when a free name would exceed the maximum length
     */
    private function findFreeNames(GraphTemplateName $original, int $count): ?array
    {
        $names = [];
        for ($copyNumber = 1; count($names) < $count; $copyNumber++) {
            $candidate = GraphTemplateName::copyName($original, $copyNumber);
            if (mb_strlen($candidate) > GraphTemplateName::MAX_LENGTH) {
                return null;
            }

            $name = new GraphTemplateName($candidate);
            if (! $this->repository->isNameUsed($name)) {
                $names[] = $name;
            }
        }

        return $names;
    }
}
