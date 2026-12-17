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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphCurve;

use ApiPlatform\Metadata\ApiProperty;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\CurveColorModeEnum;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\CurveOrder;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveComment;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveLegend;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveMetricName;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurveName;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\HexColor;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\Transparency;
use App\MonitoringConfiguration\Infrastructure\Validator\GraphMetricPattern;
use App\Shared\Infrastructure\ApiPlatform\RequestPayload;
use App\Shared\Infrastructure\Validator\Constraints\NotNullWhenProvided;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Every key is optional: a key left out leaves the setting untouched, a key sent as null clears it where it can be
 * cleared. The properties that cannot be null carry {@see NotNullWhenProvided}, since this DTO reads both cases as
 * null (see {@see RequestPayload}).
 *
 * The rules that depend on the stored curve live in the command handler: the uniqueness of the name and of the
 * metric name, the access to a new service, the line colour a manual mode needs, and the default curve that cannot
 * stop being the default by itself.
 *
 * Do not add an `id` property here: it would flip a missing-curve 404 into a 422 via InvalidReferenceExceptionListener.
 */
final readonly class PatchGraphCurveInput
{
    public function __construct(
        #[NotNullWhenProvided]
        #[Assert\Sequentially([
            new Assert\NotBlank(allowNull: true, normalizer: 'trim'),
            new Assert\Length(max: GraphCurveName::MAX_LENGTH, normalizer: 'trim'),
            new Assert\Regex(pattern: GraphCurveName::FORBIDDEN_CHARACTERS_PATTERN, message: CreateGraphCurveInput::FORBIDDEN_CHARACTERS_MESSAGE, match: false, normalizer: 'trim'),
        ])]
        public ?string $name = null,

        #[NotNullWhenProvided]
        #[Assert\Sequentially([
            new Assert\NotBlank(allowNull: true, normalizer: 'trim'),
            new Assert\Length(max: GraphCurveMetricName::MAX_LENGTH, normalizer: 'trim'),
            new Assert\Regex(pattern: GraphCurveName::FORBIDDEN_CHARACTERS_PATTERN, message: CreateGraphCurveInput::FORBIDDEN_CHARACTERS_MESSAGE, match: false, normalizer: 'trim'),
            new GraphMetricPattern(),
        ])]
        public ?string $metricName = null,

        #[ApiProperty(description: 'Null makes the curve global')]
        #[Assert\Valid]
        public ?GraphCurveServiceInput $service = null,

        #[Assert\Length(max: GraphCurveLegend::MAX_LENGTH, normalizer: 'trim')]
        #[Assert\Regex(pattern: GraphCurveName::FORBIDDEN_CHARACTERS_PATTERN, message: CreateGraphCurveInput::FORBIDDEN_CHARACTERS_MESSAGE, match: false, normalizer: 'trim')]
        public ?string $legend = null,

        #[NotNullWhenProvided]
        public ?CurveColorModeEnum $colorMode = null,

        #[Assert\Regex(pattern: HexColor::PATTERN, message: CreateGraphCurveInput::COLOR_MESSAGE)]
        public ?string $lineColor = null,

        #[NotNullWhenProvided]
        public ?bool $isFilled = null,

        #[Assert\Regex(pattern: HexColor::PATTERN, message: CreateGraphCurveInput::COLOR_MESSAGE)]
        public ?string $areaColor = null,

        #[NotNullWhenProvided]
        #[Assert\Range(min: Transparency::MIN, max: Transparency::MAX)]
        public ?int $transparency = null,

        #[NotNullWhenProvided]
        public ?bool $isInverted = null,

        #[NotNullWhenProvided]
        public ?bool $isStacked = null,

        #[Assert\Range(min: CurveOrder::MIN, max: CurveOrder::MAX)]
        public ?int $order = null,

        #[NotNullWhenProvided]
        #[Assert\Valid]
        public ?GraphCurveLegendValuesInput $legendValues = null,

        #[NotNullWhenProvided]
        public ?bool $roundMinMax = null,

        #[ApiProperty(description: 'true makes the curve the default one in place of the current default; the default curve cannot be unset by itself')]
        #[NotNullWhenProvided]
        public ?bool $isDefault = null,

        #[Assert\Length(max: GraphCurveComment::MAX_LENGTH, countUnit: Assert\Length::COUNT_BYTES, maxMessage: CreateGraphCurveInput::COMMENT_TOO_LONG_MESSAGE)]
        public ?string $comment = null,
    ) {
    }
}
