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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\GraphCurve;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\MonitoringConfiguration\Application\Command\DuplicatedGraphCurves;
use App\MonitoringConfiguration\Application\Command\DuplicateGraphCurvesCommand;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveName;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphCurve\DuplicateGraphCurveResource;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphCurve\DuplicateGraphCurvesInput;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Application\Command\CommandBus;
use App\Shared\Domain\Collection;
use Symfony\Bundle\SecurityBundle\Security;
use Webmozart\Assert\Assert;

/**
 * Answers one member per copy made, then one per requested curve that could not be copied, as the duplication of
 * commands does.
 *
 * @implements ProcessorInterface<DuplicateGraphCurvesInput, list<DuplicateGraphCurveResource>>
 */
final readonly class DuplicateGraphCurvesProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBus $commandBus,
        private Security $security,
        private GraphCurveResourceBuilder $resourceBuilder,
    ) {
    }

    /**
     * @param mixed $data
     * @return list<DuplicateGraphCurveResource>
     */
    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): array
    {
        Assert::isInstanceOf($data, DuplicateGraphCurvesInput::class);

        $credentialUser = $this->security->getUser();
        Assert::isInstanceOf($credentialUser, CredentialUser::class);

        $result = $this->commandBus->execute(new DuplicateGraphCurvesCommand(
            ids: new Collection(array_map(static fn (int $id): GraphCurveId => new GraphCurveId($id), array_values($data->ids)), GraphCurveId::class),
            copiesPerCurve: $data->nbDuplicates,
            actor: $credentialUser->credential->actingUser(),
        ));
        Assert::isInstanceOf($result, DuplicatedGraphCurves::class);

        $outputs = [];
        foreach ($this->resourceBuilder->buildAll($result->copies) as $copy) {
            $outputs[] = new DuplicateGraphCurveResource($copy, 204, 'Graph curve duplicated successfully');
        }
        foreach ($result->missingIds as $id) {
            $outputs[] = new DuplicateGraphCurveResource(null, 404, "Graph curve with ID {$id} not found", $id);
        }
        foreach ($result->nameTooLongIds as $id) {
            $outputs[] = new DuplicateGraphCurveResource(
                null,
                422,
                sprintf('The copies of the graph curve with ID %d would have a name longer than %d characters', $id, GraphCurveName::MAX_LENGTH),
                $id,
            );
        }

        return $outputs;
    }
}
