import { useTheme } from '@mui/material';

import {
  formatMetricValueWithUnit,
  getColorFromDataAndTresholds,
  LineChartData
} from '@centreon/ui';
import { Tooltip } from '@centreon/ui/components';

import { clamp, isNil } from 'ramda';
import { Link } from 'react-router';

import { FormThreshold } from '../../models';
import useThresholds from '../../useThresholds';
import { getResourcesUrlForMetricsWidgets } from '../../utils';
import { Resource } from './models';

interface Props {
  displayAsRaw: boolean;
  isFromPreview?: boolean;
  metricTop: Resource;
  rank: number;
  showLabels: boolean;
  thresholds: FormThreshold;
  unit: string;
}

// One line of the ranking: its rank, the resource, its value in the color of
// its thresholds, and a slim bar with a tick per threshold.
export const RankedMetric = ({
  displayAsRaw,
  isFromPreview,
  metricTop,
  rank,
  showLabels,
  thresholds,
  unit
}: Props): JSX.Element => {
  const theme = useTheme();

  const data: LineChartData = {
    global: {},
    metrics: [
      {
        average_value: null,
        crit: metricTop.criticalHighThreshold,
        critical_high_threshold: metricTop.criticalHighThreshold,
        critical_low_threshold: metricTop.criticalLowThreshold,
        data: [metricTop.currentValue],
        legend: metricTop.name,
        maximum_value: metricTop.max,
        metric: metricTop.name,
        metric_id: metricTop.id,
        minimum_value: metricTop.min,
        unit,
        warning_high_threshold: metricTop.warningHighThreshold,
        warning_low_threshold: metricTop.warningLowThreshold
      }
    ],
    times: []
  } as unknown as LineChartData;

  const formattedThresholds = useThresholds({
    data,
    displayAsRaw,
    metricName: `${metricTop.parentName}_${metricTop.name}`,
    thresholds
  }) ?? { critical: [], enabled: false, warning: [] };

  const value = metricTop.currentValue;
  const hasValue = !isNil(value);

  const color = hasValue
    ? getColorFromDataAndTresholds({
        data: value,
        theme,
        thresholds: formattedThresholds as never
      })
    : 'var(--color-text-disabled)';

  const ticks = formattedThresholds.enabled
    ? [
        ...formattedThresholds.warning.map((threshold) => ({
          ...threshold,
          color: 'var(--color-warning-main)',
          type: 'warning'
        })),
        ...formattedThresholds.critical.map((threshold) => ({
          ...threshold,
          color: 'var(--color-error-main)',
          type: 'critical'
        }))
      ].filter(({ value: tick }) => !isNil(tick) && tick > 0)
    : [];

  // The same scale as the single bar: the metric's maximum, or a little past
  // its highest threshold, or the value itself.
  const scaleMax =
    Math.max(
      metricTop.max ?? 0,
      ...ticks.map(({ value: tick }) => (tick as number) * 1.1),
      value ?? 0
    ) || 1;
  const toPercent = (current: number): number =>
    clamp(0, 100, (current / scaleMax) * 100);

  const resourceUrl = getResourcesUrlForMetricsWidgets(metricTop);

  return (
    <li className="grid grid-cols-[1.25rem_minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1 border-b border-divider py-1 leading-5 last:border-b-0">
      <span className="text-right text-xs font-medium tabular-nums text-text-secondary">
        {rank}
      </span>
      <Tooltip
        followCursor={false}
        label={`${metricTop.parentName} / ${metricTop.name}`}
        placement="top"
      >
        <Link
          className="min-w-0 truncate text-sm text-text-primary no-underline hover:underline"
          data-testid={`link to ${metricTop.name}`}
          onClick={(event) => isFromPreview && event.preventDefault()}
          target="_blank"
          to={resourceUrl}
        >
          <span className="font-medium">{metricTop.parentName}</span>
          <span className="text-text-secondary">
            {' · '}
            {metricTop.name}
          </span>
        </Link>
      </Tooltip>
      {showLabels ? (
        <span
          className="text-sm font-semibold tabular-nums"
          data-testid="ranked-metric-value"
          style={{ color }}
        >
          {hasValue
            ? formatMetricValueWithUnit({
                base: 1000,
                isRaw: displayAsRaw,
                unit,
                value
              })
            : '–'}
        </span>
      ) : (
        <span />
      )}
      <div className="relative col-span-2 col-start-2 h-1.5 rounded-full bg-divider">
        <div
          className="h-full rounded-full transition-[width] duration-500"
          data-testid={`${value}-bar-${color}`}
          style={{
            backgroundColor: color,
            width: `${hasValue ? toPercent(value) : 0}%`
          }}
        />
        {ticks.map(({ color: tickColor, label, type, value: tick }) => (
          <Tooltip followCursor={false} key={label} label={label}>
            <span
              className="absolute -top-0.5 h-2.5 w-0.5 -translate-x-1/2 rounded-full"
              data-testid={`${type}-line-${tick}-tooltip`}
              style={{
                backgroundColor: tickColor,
                left: `${toPercent(tick as number)}%`
              }}
            />
          </Tooltip>
        ))}
      </div>
    </li>
  );
};
