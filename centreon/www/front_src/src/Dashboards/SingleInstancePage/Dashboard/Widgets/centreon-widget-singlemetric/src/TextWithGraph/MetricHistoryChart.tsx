import {
  bisectDate,
  formatMetricValueWithUnit,
  getDates,
  getTimeSeries,
  getXScale,
  type LineChartData,
  useLocaleDateTimeFormat
} from '@centreon/ui';
import { Tooltip } from '@centreon/ui/components';

import { scaleLinear } from '@visx/scale';
import { Area, LinePath } from '@visx/shape';
import { head, isNil } from 'ramda';
import { type MouseEvent, type ReactElement, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { labelMetricHistory } from '../translatedLabels';

type TimeValue = ReturnType<typeof getTimeSeries>[number];

const lineWidth = 1.5;
const areaOpacity = 0.2;
const hoveredPointRadius = 3;

interface Props {
  color: string;
  displayAsRaw?: boolean;
  domain: [number, number];
  height: number;
  history: LineChartData;
  unit: string;
  width: number;
}

// The recent values of the metric as an area that fills the tile, with no
// axis: the value written over it stays the focus.
const MetricHistoryChart = ({
  color,
  displayAsRaw,
  domain,
  height,
  history,
  unit,
  width
}: Props): ReactElement => {
  const { t } = useTranslation();
  const { toDateTime } = useLocaleDateTimeFormat();
  const [hoveredPoint, setHoveredPoint] = useState<TimeValue | null>(null);

  const metricId = head(history.metrics)?.metric_id as number;

  const timeSeries = getTimeSeries(history);
  const dates = getDates(timeSeries);

  const xScale = getXScale({ dataTime: timeSeries, valueWidth: width });
  // The line keeps its whole width when it reaches the top of the domain.
  const yScale = scaleLinear<number>({ domain, range: [height, lineWidth] });

  const getValue = (point: TimeValue): number | null => point[metricId] ?? null;
  const isDefined = (point: TimeValue): boolean => !isNil(getValue(point));
  const getX = (point: TimeValue): number => xScale(new Date(point.timeTick));
  const getY = (point: TimeValue): number => yScale(getValue(point) ?? 0);

  const showHoveredPoint = (event: MouseEvent<SVGSVGElement>): void => {
    const { left } = event.currentTarget.getBoundingClientRect();
    const date = xScale.invert(event.clientX - left);
    const point = timeSeries[bisectDate(dates, date)];

    setHoveredPoint(point && isDefined(point) ? point : null);
  };

  const hideHoveredPoint = (): void => {
    setHoveredPoint(null);
  };

  const tooltipLabel = hoveredPoint ? (
    <div className="flex flex-col">
      <span>{toDateTime(hoveredPoint.timeTick)}</span>
      <strong>
        {formatMetricValueWithUnit({
          isRaw: displayAsRaw,
          unit,
          value: getValue(hoveredPoint)
        })}
      </strong>
    </div>
  ) : (
    ''
  );

  return (
    <Tooltip
      followCursor
      isOpen={!isNil(hoveredPoint)}
      label={tooltipLabel}
      position="top"
    >
      <svg
        aria-label={t(labelMetricHistory)}
        className="absolute inset-0"
        height={height}
        onMouseLeave={hideHoveredPoint}
        onMouseMove={showHoveredPoint}
        role="img"
        width={width}
      >
        <Area<TimeValue>
          data={timeSeries}
          defined={isDefined}
          fill={color}
          fillOpacity={areaOpacity}
          x={getX}
          y0={yScale(0)}
          y1={getY}
        />
        <LinePath<TimeValue>
          data={timeSeries}
          defined={isDefined}
          stroke={color}
          strokeLinecap="round"
          strokeLinejoin="round"
          strokeWidth={lineWidth}
          x={getX}
          y={getY}
        />
        {hoveredPoint && (
          <circle
            cx={getX(hoveredPoint)}
            cy={getY(hoveredPoint)}
            fill={color}
            r={hoveredPointRadius}
          />
        )}
      </svg>
    </Tooltip>
  );
};

export default MetricHistoryChart;
