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

use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphCurve\GraphCurveLegendValuesOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphCurve\GraphCurveResource;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphCurve\GraphCurveServiceOutput;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * @implements TransformerInterface<GraphCurveView, GraphCurveResource>
 */
final readonly class GraphCurveResourceTransformer implements TransformerInterface
{
    public function transform(mixed $from): GraphCurveResource
    {
        $curve = $from->curve;

        return new GraphCurveResource(
            id: $curve->id()->value,
            name: $curve->name->value,
            metricName: $curve->metricName->value,
            service: $curve->service !== null
                ? new GraphCurveServiceOutput(
                    hostId: $curve->service->hostId->value,
                    serviceId: $curve->service->serviceId->value,
                    hostName: $from->hostName,
                    serviceName: $from->serviceName,
                )
                : null,
            legend: $curve->legend?->value,
            colorMode: $curve->lineColor->mode,
            lineColor: $curve->lineColor->color?->value,
            isFilled: $curve->isFilled,
            areaColor: $curve->areaColor?->value,
            transparency: $curve->transparency->value,
            isInverted: $curve->isInverted,
            isStacked: $curve->isStacked,
            order: $curve->order?->value,
            legendValues: new GraphCurveLegendValuesOutput(
                minimum: $curve->legendValues->minimum,
                maximum: $curve->legendValues->maximum,
                average: $curve->legendValues->average,
            ),
            roundMinMax: $curve->roundMinMax,
            isDefault: $curve->isDefault,
            comment: $curve->comment?->value,
        );
    }
}
