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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphTemplate;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\MonitoringConfiguration\Application\Command\DuplicatedGraphTemplates;
use App\MonitoringConfiguration\Application\Command\DuplicateGraphTemplatesCommand;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateName;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphTemplate\DuplicateGraphTemplateResource;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphTemplate\DuplicateGraphTemplatesInput;
use App\Shared\Application\Command\CommandBus;
use App\Shared\Domain\Collection;
use Webmozart\Assert\Assert;

/**
 * Answers one member per copy made, then one per requested template that could not be copied, as the duplication of
 * graph curves does.
 *
 * @implements ProcessorInterface<DuplicateGraphTemplatesInput, list<DuplicateGraphTemplateResource>>
 */
final readonly class DuplicateGraphTemplatesProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBus $commandBus,
        private GraphTemplateResourceBuilder $resourceBuilder,
    ) {
    }

    /**
     * @param mixed $data
     *
     * @return list<DuplicateGraphTemplateResource>
     */
    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): array
    {
        Assert::isInstanceOf($data, DuplicateGraphTemplatesInput::class);

        $result = $this->commandBus->execute(new DuplicateGraphTemplatesCommand(
            ids: new Collection(array_map(static fn (int $id): GraphTemplateId => new GraphTemplateId($id), array_values($data->ids)), GraphTemplateId::class),
            copiesPerTemplate: $data->nbDuplicates,
        ));
        Assert::isInstanceOf($result, DuplicatedGraphTemplates::class);

        $outputs = [];
        foreach ($this->resourceBuilder->buildAll($result->copies) as $copy) {
            $outputs[] = new DuplicateGraphTemplateResource($copy, 204, 'Graph template duplicated successfully');
        }
        foreach ($result->missingIds as $id) {
            $outputs[] = new DuplicateGraphTemplateResource(null, 404, "Graph template with ID {$id} not found", $id);
        }
        foreach ($result->nameTooLongIds as $id) {
            $outputs[] = new DuplicateGraphTemplateResource(
                null,
                422,
                sprintf('The copies of the graph template with ID %d would have a name longer than %d characters', $id, GraphTemplateName::MAX_LENGTH),
                $id,
            );
        }
        foreach ($result->forbiddenCharacterIds as $id) {
            $outputs[] = new DuplicateGraphTemplateResource(
                null,
                422,
                sprintf('The name of the graph template with ID %d contains "<", ">" or control characters: rename it before duplicating it', $id),
                $id,
            );
        }

        return $outputs;
    }
}
