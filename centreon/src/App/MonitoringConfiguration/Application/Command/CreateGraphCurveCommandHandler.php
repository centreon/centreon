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

use App\MonitoringConfiguration\Application\Service\GraphCurveDefaultSwitcher;
use App\MonitoringConfiguration\Application\Service\GraphCurveServiceChecker;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\CurveColorModeEnum;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\CurveLineColor;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurve;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\HexColor;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Exception\GraphCurveAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\GraphCurveLineColorRequiredException;
use App\MonitoringConfiguration\Domain\Repository\GraphCurveRepository;
use App\Shared\Application\Command\AsCommandHandler;

#[AsCommandHandler]
final readonly class CreateGraphCurveCommandHandler
{
    public function __construct(
        private GraphCurveRepository $repository,
        private GraphCurveServiceChecker $serviceChecker,
        private GraphCurveDefaultSwitcher $defaultSwitcher,
    ) {
    }

    public function __invoke(CreateGraphCurveCommand $command): GraphCurve
    {
        if ($command->service instanceof HostServicePair) {
            $this->serviceChecker->assertAccessible($command->service, $command->actor);
        }

        if ($command->colorMode === CurveColorModeEnum::Manual && ! $command->lineColor instanceof HexColor) {
            throw new GraphCurveLineColorRequiredException();
        }

        if ($this->repository->isNameUsed($command->name, $command->service)) {
            throw GraphCurveAlreadyExistsException::withName($command->name->value);
        }

        if ($this->repository->isMetricNameUsed($command->metricName, $command->service)) {
            throw GraphCurveAlreadyExistsException::withMetricName($command->metricName->value);
        }

        $curve = new GraphCurve(
            id: null,
            name: $command->name,
            metricName: $command->metricName,
            service: $command->service,
            legend: $command->legend,
            lineColor: new CurveLineColor($command->colorMode, $command->lineColor),
            isFilled: $command->isFilled,
            areaColor: $command->areaColor,
            transparency: $command->transparency,
            isInverted: $command->isInverted,
            isStacked: $command->isStacked,
            order: $command->order,
            legendValues: $command->legendValues,
            roundMinMax: $command->roundMinMax,
            isDefault: $command->isDefault,
            comment: $command->comment,
        );

        if ($curve->isDefault) {
            $this->defaultSwitcher->withdrawCurrentDefaults();
        }

        $this->repository->add($curve);

        return $curve;
    }
}
