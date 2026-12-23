import { useTheme } from '@mui/material';

import { isNil } from 'ramda';
import type { ReactElement } from 'react';
import useResizeObserver from 'use-resize-observer';

import type { LineChartData, Thresholds } from '../common/models';
import {
  formatMetricValueWithUnit,
  getMetricWithLatestData
} from '../common/timeSeries';
import { getColorFromDataAndTresholds } from '../common/utils';

// Bold digits average about 0.6em: `valueWidthBudget / length` cqi keeps the
// value within the width whatever its length.
const valueWidthBudget = 140;

// Every size below is relative to the widget (cqi and cqh), so that the value
// takes the height left by the thresholds, which stay right under it.
// Regular text averages about 0.55em a character, and 16px separate the two
// thresholds: long ones get smaller to stay on one line.
const getThresholdFontSize = ({
  length,
  min,
  pref
}: {
  length: number;
  min: string;
  pref: number;
}): string =>
  `clamp(${min}, min(${pref / 2}cqi, (100cqi - 16px) / ${(Math.max(length, 1) * 0.55).toFixed(2)}), 30px)`;

const getValueFontSize = ({
  length,
  thresholdFontSize
}: {
  length: number;
  thresholdFontSize?: string;
}): string => {
  const widthRatio = (valueWidthBudget / Math.max(length, 1)).toFixed(2);
  const height = thresholdFontSize
    ? `100cqh - 1.5 * ${thresholdFontSize} - 8px`
    : '100cqh';

  return `clamp(10px, min(${widthRatio}cqi, (${height}) * 0.85), 150px)`;
};

// "1.23 KiB/s" gives "1.23" and " KiB/s". A value without a leading number is
// left whole.
const splitUnit = (text: string): { amount: string; unit: string } => {
  const amount = text.match(/^-?[\d.,]+(?:e[+-]?\d+)?/)?.[0] ?? text;

  return { amount, unit: text.slice(amount.length) };
};

export interface Props {
  baseColor?: string;
  data?: LineChartData;
  displayAsRaw?: boolean;
  labels: {
    critical: string;
    warning: string;
  };
  thresholds: Thresholds;
  prefThresholds?: number;
  minThresholds?: string;
}

export const Text = ({
  thresholds,
  data,
  displayAsRaw,
  labels,
  baseColor,
  prefThresholds = 14,
  minThresholds = '10px'
}: Props): ReactElement | null => {
  const theme = useTheme();
  const { ref, width = 0 } = useResizeObserver();

  if (isNil(data)) {
    return null;
  }

  const metric = getMetricWithLatestData(data);
  const metricValue = metric?.data[0] ?? 0;
  const metricUnit = metric?.unit ?? '';

  const color = getColorFromDataAndTresholds({
    baseColor,
    data: metricValue,
    theme,
    thresholds
  });

  const warningThresholdLabels = thresholds.warning.map(({ value }) =>
    formatMetricValueWithUnit({
      unit: metricUnit,
      value
    })
  );

  const criticalThresholdLabels = thresholds.critical.map(({ value }) =>
    formatMetricValueWithUnit({
      unit: metricUnit,
      value
    })
  );

  const canDisplayThresholdLabel = width > 150;
  const warningLabel = canDisplayThresholdLabel ? `${labels.warning}: ` : '';
  const criticalLabel = canDisplayThresholdLabel ? `${labels.critical}: ` : '';

  const value =
    formatMetricValueWithUnit({
      isRaw: displayAsRaw,
      unit: metricUnit,
      value: metricValue
    }) || '';

  const { amount, unit } = splitUnit(value);
  const warningText = `${warningLabel}${warningThresholdLabels.join(' - ')}`;
  const criticalText = `${criticalLabel}${criticalThresholdLabels.join(' - ')}`;
  const thresholdFontSize = getThresholdFontSize({
    length: warningText.length + criticalText.length,
    min: minThresholds,
    pref: prefThresholds
  });

  return (
    <div className="size-full [container-type:size]" ref={ref}>
      <div className="flex h-full flex-col items-center justify-center gap-2 whitespace-nowrap">
        <div
          className="font-bold leading-none"
          data-testid="single-metric-value"
          style={{
            color,
            fontSize: getValueFontSize({
              // The unit is half the size of the digits.
              length: amount.length + unit.length / 2,
              thresholdFontSize: thresholds.enabled
                ? thresholdFontSize
                : undefined
            })
          }}
        >
          {amount}
          {unit && (
            // Raised by the difference in height, to line up with the top of
            // the digits.
            <span className="align-[0.7em] text-[0.5em]">{unit}</span>
          )}
        </div>
        {thresholds.enabled && (
          <div
            className="flex gap-4 leading-normal"
            style={{ fontSize: thresholdFontSize }}
          >
            <span className="text-[var(--color-warning-main)]">
              {warningText}
            </span>
            <span className="text-[var(--color-error-main)]">
              {criticalText}
            </span>
          </div>
        )}
      </div>
    </div>
  );
};
