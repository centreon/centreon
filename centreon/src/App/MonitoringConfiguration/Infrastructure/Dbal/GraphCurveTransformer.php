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

namespace App\MonitoringConfiguration\Infrastructure\Dbal;

use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\CurveLineColor;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\CurveOrder;
use App\MonitoringConfiguration\Domain\Aggregate\GraphCurve\GraphCurve;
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
use App\Shared\Infrastructure\TransformerInterface;

/**
 * Reads what legacy stored without ever failing on it: the quotes legacy HTML-encoded are decoded, a text is made
 * valid (markup and control characters blanked, trimmed, cut to its length), an unreadable colour, transparency or
 * order reads as unset, and a manual line without a readable colour reads as random.
 *
 * @phpstan-import-type RowTypeAlias from DbalGraphCurveRepository
 *
 * @implements TransformerInterface<RowTypeAlias, GraphCurve>
 */
final readonly class GraphCurveTransformer implements TransformerInterface
{
    /** The encodings legacy applied to the texts it stored (HtmlAnalyzer::sanitizeAndRemoveTags()). */
    private const LEGACY_ENCODED_QUOTES = ['&#39;' => "'", '&#34;' => '"'];

    /**
     * @param RowTypeAlias $from
     */
    public function transform(mixed $from): GraphCurve
    {
        $id = (int) $from['compo_id'];
        $lineColor = $this->color($from['ds_color_line']);

        return new GraphCurve(
            id: new GraphCurveId($id),
            name: new GraphCurveName($this->text($from['name'], GraphCurveName::MAX_LENGTH) ?? $this->fallbackName($id)),
            metricName: new GraphCurveMetricName($this->text($from['ds_name'], GraphCurveMetricName::MAX_LENGTH) ?? $this->fallbackName($id)),
            service: $this->service($from['host_id'], $from['service_id']),
            legend: ($legend = $this->text($from['ds_legend'], GraphCurveLegend::MAX_LENGTH)) !== null ? new GraphCurveLegend($legend) : null,
            lineColor: $from['ds_color_line_mode'] === DbalGraphCurveRepository::COLOR_MODE_RANDOM || ! $lineColor instanceof HexColor
                ? CurveLineColor::random($lineColor)
                : CurveLineColor::manual($lineColor),
            isFilled: $from['ds_filled'] === '1',
            areaColor: $this->color($from['ds_color_area']),
            transparency: $this->transparency($from['ds_transparency']),
            isInverted: $from['ds_invert'] === '1',
            isStacked: $from['ds_stack'] === '1',
            order: $this->order($from['ds_order']),
            legendValues: new LegendValues(
                minimum: $from['ds_min'] === '1',
                maximum: $from['ds_max'] === '1',
                average: $from['ds_average'] === '1',
            ),
            roundMinMax: $from['ds_minmax_int'] === '1',
            isDefault: $from['default_tpl1'] === '1',
            comment: $this->comment($from['comment']),
        );
    }

    private function text(?string $stored, int $maxLength): ?string
    {
        if ($stored === null) {
            return null;
        }

        $text = (string) preg_replace(GraphCurveName::FORBIDDEN_CHARACTERS_PATTERN, ' ', strtr($stored, self::LEGACY_ENCODED_QUOTES));
        $text = trim(mb_substr(trim($text), 0, $maxLength));

        return $text !== '' ? $text : null;
    }

    private function fallbackName(int $id): string
    {
        return 'curve_' . $id;
    }

    private function comment(?string $stored): ?GraphCurveComment
    {
        if ($stored === null || trim($stored) === '') {
            return null;
        }

        return new GraphCurveComment(mb_substr(strtr($stored, self::LEGACY_ENCODED_QUOTES), 0, GraphCurveComment::MAX_LENGTH));
    }

    private function color(?string $stored): ?HexColor
    {
        $stored = trim((string) $stored);
        // the short form "#RGB" is read as "#RRGGBB"
        if (preg_match('/^#([0-9A-Fa-f])([0-9A-Fa-f])([0-9A-Fa-f])$/', $stored, $matches) === 1) {
            $stored = '#' . $matches[1] . $matches[1] . $matches[2] . $matches[2] . $matches[3] . $matches[3];
        }

        return preg_match(HexColor::PATTERN, $stored) === 1 ? new HexColor($stored) : null;
    }

    private function transparency(?string $stored): Transparency
    {
        $value = filter_var(
            trim((string) $stored),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => Transparency::MIN, 'max_range' => Transparency::MAX]],
        );

        return is_int($value) ? new Transparency($value) : Transparency::default();
    }

    private function order(int|string|null $stored): ?CurveOrder
    {
        $value = filter_var(
            $stored,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => CurveOrder::MIN, 'max_range' => CurveOrder::MAX]],
        );

        return is_int($value) ? new CurveOrder($value) : null;
    }

    private function service(int|string|null $hostId, int|string|null $serviceId): ?HostServicePair
    {
        if ((int) $hostId <= 0 || (int) $serviceId <= 0) {
            return null;
        }

        return new HostServicePair(new HostId((int) $hostId), new ServiceId((int) $serviceId));
    }
}
