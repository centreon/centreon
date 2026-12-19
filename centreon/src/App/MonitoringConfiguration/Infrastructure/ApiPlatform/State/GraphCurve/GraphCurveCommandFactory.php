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

use App\MonitoringConfiguration\Application\Command\CreateGraphCurveCommand;
use App\MonitoringConfiguration\Application\Command\PatchGraphCurveCommand;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\CurveColorModeEnum;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\CurveOrder;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveComment;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveLegend;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveMetricName;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveName;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\HexColor;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\LegendValues;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\Transparency;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphCurve\CreateGraphCurveInput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphCurve\GraphCurveLegendValuesInput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphCurve\GraphCurveServiceInput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphCurve\PatchGraphCurveInput;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\NoValue;
use App\Shared\Infrastructure\ApiPlatform\RequestPayload;
use Webmozart\Assert\Assert;

/**
 * Builds the commands from the validated Input DTOs: the texts are trimmed, and a blank optional text reads as null.
 * For a partial update, a key left out becomes {@see NoValue} and a key sent as null clears the setting.
 */
final readonly class GraphCurveCommandFactory
{
    public function create(CreateGraphCurveInput $input, ActingUser $actor): CreateGraphCurveCommand
    {
        return new CreateGraphCurveCommand(
            actor: $actor,
            name: new GraphCurveName(trim($input->name)),
            metricName: new GraphCurveMetricName(trim($input->metricName)),
            service: $this->service($input->service),
            legend: $this->legend($input->legend),
            colorMode: $input->colorMode,
            lineColor: $this->color($input->lineColor),
            isFilled: $input->isFilled,
            areaColor: $this->color($input->areaColor),
            transparency: new Transparency($input->transparency),
            isInverted: $input->isInverted,
            isStacked: $input->isStacked,
            order: $input->order !== null ? new CurveOrder($input->order) : null,
            legendValues: $input->legendValues instanceof GraphCurveLegendValuesInput
                ? $this->legendValues($input->legendValues)
                : LegendValues::default(),
            roundMinMax: $input->roundMinMax,
            isDefault: $input->isDefault,
            comment: $this->comment($input->comment),
        );
    }

    public function patch(GraphCurveId $id, ActingUser $actor, PatchGraphCurveInput $input, RequestPayload $payload): PatchGraphCurveCommand
    {
        return new PatchGraphCurveCommand(
            id: $id,
            actor: $actor,
            name: $this->provided($payload, 'name', fn (): GraphCurveName => new GraphCurveName(trim($this->required($input->name)))),
            metricName: $this->provided($payload, 'metric_name', fn (): GraphCurveMetricName => new GraphCurveMetricName(trim($this->required($input->metricName)))),
            service: $this->provided($payload, 'service', fn (): ?HostServicePair => $this->service($input->service)),
            legend: $this->provided($payload, 'legend', fn (): ?GraphCurveLegend => $this->legend($input->legend)),
            colorMode: $this->provided($payload, 'color_mode', fn (): CurveColorModeEnum => $this->required($input->colorMode)),
            lineColor: $this->provided($payload, 'line_color', fn (): ?HexColor => $this->color($input->lineColor)),
            isFilled: $this->provided($payload, 'is_filled', fn (): bool => $this->required($input->isFilled)),
            areaColor: $this->provided($payload, 'area_color', fn (): ?HexColor => $this->color($input->areaColor)),
            transparency: $this->provided($payload, 'transparency', fn (): Transparency => new Transparency($this->required($input->transparency))),
            isInverted: $this->provided($payload, 'is_inverted', fn (): bool => $this->required($input->isInverted)),
            isStacked: $this->provided($payload, 'is_stacked', fn (): bool => $this->required($input->isStacked)),
            order: $this->provided($payload, 'order', static fn (): ?CurveOrder => $input->order !== null ? new CurveOrder($input->order) : null),
            legendValues: $this->provided($payload, 'legend_values', fn (): LegendValues => $this->legendValues($this->required($input->legendValues))),
            roundMinMax: $this->provided($payload, 'round_min_max', fn (): bool => $this->required($input->roundMinMax)),
            isDefault: $this->provided($payload, 'is_default', fn (): bool => $this->required($input->isDefault)),
            comment: $this->provided($payload, 'comment', fn (): ?GraphCurveComment => $this->comment($input->comment)),
        );
    }

    private function service(?GraphCurveServiceInput $input): ?HostServicePair
    {
        if (! $input instanceof GraphCurveServiceInput) {
            return null;
        }

        return new HostServicePair(new HostId($this->required($input->hostId)), new ServiceId($this->required($input->serviceId)));
    }

    private function legend(?string $legend): ?GraphCurveLegend
    {
        $legend = $legend !== null ? trim($legend) : '';

        return $legend !== '' ? new GraphCurveLegend($legend) : null;
    }

    private function comment(?string $comment): ?GraphCurveComment
    {
        return $comment !== null && trim($comment) !== '' ? new GraphCurveComment($comment) : null;
    }

    private function color(?string $color): ?HexColor
    {
        return $color !== null ? new HexColor($color) : null;
    }

    private function legendValues(GraphCurveLegendValuesInput $input): LegendValues
    {
        return new LegendValues(
            minimum: $this->required($input->minimum),
            maximum: $this->required($input->maximum),
            average: $this->required($input->average),
        );
    }

    /**
     * @template T
     *
     * @param \Closure(): T $value
     *
     * @return T|NoValue
     */
    private function provided(RequestPayload $payload, string $key, \Closure $value): mixed
    {
        return $payload->has($key) ? $value() : new NoValue();
    }

    /**
     * Once a key is provided, the property that cannot be null is not: the constraint on the Input DTO has already
     * refused it.
     *
     * @template T
     *
     * @param T|null $value
     *
     * @return T
     */
    private function required(mixed $value): mixed
    {
        Assert::notNull($value);

        return $value;
    }
}
