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
use App\MonitoringConfiguration\Infrastructure\Validator\AccessibleGraphCurveService;
use App\MonitoringConfiguration\Infrastructure\Validator\GraphMetricPattern;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The texts are trimmed. The uniqueness of the name and of the metric name within the scope is checked by the
 * command handler, as it needs the stored curves.
 */
final readonly class CreateGraphCurveInput
{
    public const FORBIDDEN_CHARACTERS_MESSAGE = 'This value must not contain "<", ">" nor control characters.';
    public const COLOR_MESSAGE = 'This value must be a colour written "#RRGGBB".';
    public const LINE_COLOR_REQUIRED_MESSAGE = 'A line colour is required when the colour mode is manual.';
    public const COMMENT_TOO_LONG_MESSAGE = 'This value is too long. It should have {{ limit }} bytes or less.';

    public function __construct(
        #[Assert\Sequentially([
            new Assert\NotBlank(normalizer: 'trim'),
            new Assert\Length(max: GraphCurveName::MAX_LENGTH, normalizer: 'trim'),
            new Assert\Regex(pattern: GraphCurveName::FORBIDDEN_CHARACTERS_PATTERN, message: self::FORBIDDEN_CHARACTERS_MESSAGE, match: false, normalizer: 'trim'),
        ])]
        public string $name,

        #[ApiProperty(description: 'The metric the curve styles, matched case-insensitively; "*" stands for any characters')]
        #[Assert\Sequentially([
            new Assert\NotBlank(normalizer: 'trim'),
            new Assert\Length(max: GraphCurveMetricName::MAX_LENGTH, normalizer: 'trim'),
            new Assert\Regex(pattern: GraphCurveName::FORBIDDEN_CHARACTERS_PATTERN, message: self::FORBIDDEN_CHARACTERS_MESSAGE, match: false, normalizer: 'trim'),
            new GraphMetricPattern(),
        ])]
        public string $metricName,

        #[ApiProperty(description: 'The service the curve is restricted to; null for a global curve, which applies to every service')]
        #[Assert\Valid]
        #[AccessibleGraphCurveService]
        public ?GraphCurveServiceInput $service = null,

        #[ApiProperty(description: 'Ignored, and stored as null, on the default curve')]
        #[Assert\Length(max: GraphCurveLegend::MAX_LENGTH, normalizer: 'trim')]
        #[Assert\Regex(pattern: GraphCurveName::FORBIDDEN_CHARACTERS_PATTERN, message: self::FORBIDDEN_CHARACTERS_MESSAGE, match: false, normalizer: 'trim')]
        public ?string $legend = null,

        public CurveColorModeEnum $colorMode = CurveColorModeEnum::Random,

        #[ApiProperty(description: 'Required when the colour mode is manual', openapiContext: ['example' => '#1E90FF'])]
        #[Assert\Regex(pattern: HexColor::PATTERN, message: self::COLOR_MESSAGE)]
        #[Assert\When(
            expression: 'this.colorMode.value === "manual"',
            constraints: [new Assert\NotNull(message: self::LINE_COLOR_REQUIRED_MESSAGE)],
        )]
        public ?string $lineColor = null,

        public bool $isFilled = false,

        #[ApiProperty(description: 'When the area is filled without a colour of its own, it takes the line colour, picked at random or not')]
        #[Assert\Regex(pattern: HexColor::PATTERN, message: self::COLOR_MESSAGE)]
        public ?string $areaColor = null,

        #[ApiProperty(description: 'Transparency of the filled area, in percent')]
        #[Assert\Range(min: Transparency::MIN, max: Transparency::MAX)]
        public int $transparency = Transparency::DEFAULT,

        public bool $isInverted = false,

        public bool $isStacked = false,

        #[ApiProperty(description: 'Rank among the stacked curves')]
        #[Assert\Range(min: CurveOrder::MIN, max: CurveOrder::MAX)]
        public ?int $order = null,

        #[ApiProperty(description: 'Defaults to the average only')]
        #[Assert\Valid]
        public ?GraphCurveLegendValuesInput $legendValues = null,

        public bool $roundMinMax = false,

        #[ApiProperty(description: 'The curve becomes the default one in place of the current default')]
        public bool $isDefault = false,

        #[Assert\Length(max: GraphCurveComment::MAX_LENGTH, countUnit: Assert\Length::COUNT_BYTES, maxMessage: self::COMMENT_TOO_LONG_MESSAGE)]
        public ?string $comment = null,
    ) {
    }
}
