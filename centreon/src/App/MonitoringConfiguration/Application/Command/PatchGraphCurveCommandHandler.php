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

use App\MonitoringConfiguration\Application\Service\GraphCurveServiceChecker;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\CurveColorModeEnum;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\CurveLineColor;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurve;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\HexColor;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Exception\DefaultGraphCurveRequiredException;
use App\MonitoringConfiguration\Domain\Exception\GraphCurveAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\GraphCurveLineColorRequiredException;
use App\MonitoringConfiguration\Domain\Exception\GraphCurveNotFoundException;
use App\MonitoringConfiguration\Domain\Repository\GraphCurveRepository;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\NoValue;

#[AsCommandHandler]
final readonly class PatchGraphCurveCommandHandler
{
    public function __construct(
        private GraphCurveRepository $repository,
        private GraphCurveServiceChecker $serviceChecker,
    ) {
    }

    /**
     * @throws GraphCurveNotFoundException
     */
    public function __invoke(PatchGraphCurveCommand $command): GraphCurve
    {
        $curve = $this->repository->getById($command->id);

        $service = NoValue::resolve($command->service, $curve->service);
        $isServiceChanged = ! HostServicePair::same($service, $curve->service);
        if ($isServiceChanged && $service instanceof HostServicePair) {
            $this->serviceChecker->assertAccessible($service, $command->actor);
        }

        $colorMode = NoValue::resolve($command->colorMode, $curve->lineColor->mode);
        $lineColor = NoValue::resolve($command->lineColor, $curve->lineColor->color);
        if ($colorMode === CurveColorModeEnum::Manual && ! $lineColor instanceof HexColor) {
            throw new GraphCurveLineColorRequiredException();
        }

        $isDefault = NoValue::resolve($command->isDefault, $curve->isDefault);
        if ($curve->isDefault && ! $isDefault) {
            throw new DefaultGraphCurveRequiredException($curve->id()->value);
        }

        $updated = $curve->with(
            name: $command->name,
            metricName: $command->metricName,
            service: $command->service,
            legend: $command->legend,
            lineColor: new CurveLineColor($colorMode, $lineColor),
            isFilled: $command->isFilled,
            areaColor: $command->areaColor,
            transparency: $command->transparency,
            isInverted: $command->isInverted,
            isStacked: $command->isStacked,
            order: $command->order,
            legendValues: $command->legendValues,
            roundMinMax: $command->roundMinMax,
            comment: $command->comment,
        );

        // Only what changes is checked, so that a copy, which keeps the metric of its original, stays editable.
        if (
            ($isServiceChanged || $updated->name->value !== $curve->name->value)
            && $this->repository->isNameUsed($updated->name, $updated->service, $curve->id())
        ) {
            throw GraphCurveAlreadyExistsException::withName($updated->name->value);
        }

        if (
            ($isServiceChanged || $updated->metricName->value !== $curve->metricName->value)
            && $this->repository->isMetricNameUsed($updated->metricName, $updated->service, $curve->id())
        ) {
            throw GraphCurveAlreadyExistsException::withMetricName($updated->metricName->value);
        }

        // The default changes first: it locks the curves it involves in a set order, before update() locks this one.
        if ($isDefault && ! $curve->isDefault) {
            $this->repository->makeDefault($curve->id());
        }

        $this->repository->update($updated);

        // Read back: the default flag, and with it the legend, may have changed since the curve was read.
        return $this->repository->getById($curve->id());
    }
}
