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
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\NoValue;

/**
 * A partial update: NoValue leaves a setting as it is, null clears an optional one.
 */
final readonly class PatchGraphCurveCommand
{
    /**
     * @param ActingUser $actor whose ACL scope bounds the service the curve can be moved to
     * @param NoValue|HostServicePair|null $service null makes the curve global
     */
    public function __construct(
        public GraphCurveId $id,
        public ActingUser $actor,
        public NoValue|GraphCurveName $name = new NoValue(),
        public NoValue|GraphCurveMetricName $metricName = new NoValue(),
        public NoValue|HostServicePair|null $service = new NoValue(),
        public NoValue|GraphCurveLegend|null $legend = new NoValue(),
        public NoValue|CurveColorModeEnum $colorMode = new NoValue(),
        public NoValue|HexColor|null $lineColor = new NoValue(),
        public NoValue|bool $isFilled = new NoValue(),
        public NoValue|HexColor|null $areaColor = new NoValue(),
        public NoValue|Transparency $transparency = new NoValue(),
        public NoValue|bool $isInverted = new NoValue(),
        public NoValue|bool $isStacked = new NoValue(),
        public NoValue|CurveOrder|null $order = new NoValue(),
        public NoValue|LegendValues $legendValues = new NoValue(),
        public NoValue|bool $roundMinMax = new NoValue(),
        public NoValue|bool $isDefault = new NoValue(),
        public NoValue|GraphCurveComment|null $comment = new NoValue(),
    ) {
    }
}
