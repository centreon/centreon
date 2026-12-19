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
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveLegend;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveMetricName;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveName;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\HexColor;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\LegendValues;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\Transparency;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\Security\Domain\Aggregate\ActingUser;

final readonly class CreateGraphCurveCommand
{
    /**
     * @param ActingUser $actor whose ACL scope bounds the service the curve can be restricted to
     * @param ?HostServicePair $service null for a global curve
     */
    public function __construct(
        public ActingUser $actor,
        public GraphCurveName $name,
        public GraphCurveMetricName $metricName,
        public ?HostServicePair $service,
        public ?GraphCurveLegend $legend,
        public CurveColorModeEnum $colorMode,
        public ?HexColor $lineColor,
        public bool $isFilled,
        public ?HexColor $areaColor,
        public Transparency $transparency,
        public bool $isInverted,
        public bool $isStacked,
        public ?CurveOrder $order,
        public LegendValues $legendValues,
        public bool $roundMinMax,
        public bool $isDefault,
        public ?GraphCurveComment $comment,
    ) {
    }
}
