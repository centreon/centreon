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

namespace App\MonitoringConfiguration\Domain\Aggregate\GraphCurve;

use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\NoValue;

/**
 * How the graphs draw a metric: a global curve styles the metrics of every service, a curve scoped to a service
 * only those of that service, and wins over a global one. The default curve styles every metric no other curve
 * matches.
 *
 * @extends AggregateRoot<GraphCurveId>
 */
final class GraphCurve extends AggregateRoot
{
    /** Always null on the default curve: the graphs print the metric name in its place. */
    public readonly ?GraphCurveLegend $legend;

    /**
     * @param ?HostServicePair $service the service the curve is restricted to, null for a global curve
     * @param ?HexColor $areaColor the area's own colour, null to fill it with the line colour
     */
    public function __construct(
        ?GraphCurveId $id,
        public readonly GraphCurveName $name,
        public readonly GraphCurveMetricName $metricName,
        public readonly ?HostServicePair $service = null,
        ?GraphCurveLegend $legend = null,
        public readonly CurveLineColor $lineColor = new CurveLineColor(CurveColorModeEnum::Random, null),
        public readonly bool $isFilled = false,
        public readonly ?HexColor $areaColor = null,
        public readonly Transparency $transparency = new Transparency(Transparency::DEFAULT),
        public readonly bool $isInverted = false,
        public readonly bool $isStacked = false,
        public readonly ?CurveOrder $order = null,
        public readonly LegendValues $legendValues = new LegendValues(minimum: false, maximum: false, average: true),
        public readonly bool $roundMinMax = false,
        public readonly bool $isDefault = false,
        public readonly ?GraphCurveComment $comment = null,
    ) {
        parent::__construct($id);

        $this->legend = $isDefault ? null : $legend;
    }

    public function isGlobal(): bool
    {
        return ! $this->service instanceof HostServicePair;
    }

    /**
     * The colour the graphs fill the area with: its own, else the manual line colour, as legacy stores it. A random
     * line leaves it empty: the graphs then fill it with the colour they picked.
     */
    public function drawnAreaColor(): ?HexColor
    {
        return $this->areaColor ?? ($this->lineColor->isManual() ? $this->lineColor->color : null);
    }

    /**
     * A copy of this curve with the provided properties replaced: NoValue keeps the current one, null clears an
     * optional one. The default flag is kept: the repository changes it, as it involves the previous default.
     */
    public function with(
        NoValue|GraphCurveName $name = new NoValue(),
        NoValue|GraphCurveMetricName $metricName = new NoValue(),
        NoValue|HostServicePair|null $service = new NoValue(),
        NoValue|GraphCurveLegend|null $legend = new NoValue(),
        NoValue|CurveLineColor $lineColor = new NoValue(),
        NoValue|bool $isFilled = new NoValue(),
        NoValue|HexColor|null $areaColor = new NoValue(),
        NoValue|Transparency $transparency = new NoValue(),
        NoValue|bool $isInverted = new NoValue(),
        NoValue|bool $isStacked = new NoValue(),
        NoValue|CurveOrder|null $order = new NoValue(),
        NoValue|LegendValues $legendValues = new NoValue(),
        NoValue|bool $roundMinMax = new NoValue(),
        NoValue|GraphCurveComment|null $comment = new NoValue(),
    ): self {
        return new self(
            id: $this->id(),
            name: NoValue::resolve($name, $this->name),
            metricName: NoValue::resolve($metricName, $this->metricName),
            service: NoValue::resolve($service, $this->service),
            legend: NoValue::resolve($legend, $this->legend),
            lineColor: NoValue::resolve($lineColor, $this->lineColor),
            isFilled: NoValue::resolve($isFilled, $this->isFilled),
            areaColor: NoValue::resolve($areaColor, $this->areaColor),
            transparency: NoValue::resolve($transparency, $this->transparency),
            isInverted: NoValue::resolve($isInverted, $this->isInverted),
            isStacked: NoValue::resolve($isStacked, $this->isStacked),
            order: NoValue::resolve($order, $this->order),
            legendValues: NoValue::resolve($legendValues, $this->legendValues),
            roundMinMax: NoValue::resolve($roundMinMax, $this->roundMinMax),
            isDefault: $this->isDefault,
            comment: NoValue::resolve($comment, $this->comment),
        );
    }

    /**
     * A copy of this curve under another name, never the default, with no id until it is stored.
     */
    public function duplicate(GraphCurveName $name): self
    {
        return new self(
            id: null,
            name: $name,
            metricName: $this->metricName,
            service: $this->service,
            legend: $this->legend,
            lineColor: $this->lineColor,
            isFilled: $this->isFilled,
            areaColor: $this->areaColor,
            transparency: $this->transparency,
            isInverted: $this->isInverted,
            isStacked: $this->isStacked,
            order: $this->order,
            legendValues: $this->legendValues,
            roundMinMax: $this->roundMinMax,
            isDefault: false,
            comment: $this->comment,
        );
    }
}
