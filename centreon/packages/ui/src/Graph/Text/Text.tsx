import { useTheme } from '@mui/material';

import { isNil } from 'ramda';
import { Fragment, type ReactElement } from 'react';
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
// `length` counts the characters at the size of the threshold numbers, and 20px
// separate the two thresholds: long ones get smaller to stay on one line.
const getThresholdFontSize = ({
  length,
  min,
  pref
}: {
  length: number;
  min: string;
  pref: number;
}): string =>
  `clamp(${min}, min(${pref * 0.625}cqi, (100cqi - 20px) / ${(Math.max(length, 1) * 0.6).toFixed(2)}), 38px)`;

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

// The unit is half the size of the digits.
const getLength = (text: string): number => {
  const { amount, unit } = splitUnit(text);

  return amount.length + unit.length / 2;
};

const thresholdLabelRatio = 0.6;

const getThresholdLength = ({ label, values }: Threshold): number =>
  label.length * thresholdLabelRatio +
  values.reduce((length, value) => length + getLength(value), 0) +
  // The separator of a range.
  (values.length - 1) * 2;

const Amount = ({ text }: { text: string }): ReactElement => {
  const { amount, unit } = splitUnit(text);

  return (
    <>
      {amount}
      {unit && (
        // Raised by the difference in height, to line up with the top of the
        // digits.
        <span className="align-[0.7em] text-[0.5em]">{unit}</span>
      )}
    </>
  );
};

interface Threshold {
  label: string;
  values: Array<string>;
}

const ThresholdText = ({
  className,
  label,
  values
}: Threshold & { className: string }): ReactElement => (
  <span>
    {label && (
      <span
        className="text-text-secondary"
        style={{ fontSize: `${thresholdLabelRatio}em` }}
      >
        {`${label} `}
      </span>
    )}
    <span className={`font-bold ${className}`}>
      {values.map((value, index) => (
        <Fragment key={value}>
          {index > 0 && ' – '}
          <Amount text={value} />
        </Fragment>
      ))}
    </span>
  </span>
);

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
  const warningLabel = canDisplayThresholdLabel ? labels.warning : '';
  const criticalLabel = canDisplayThresholdLabel ? labels.critical : '';

  const value =
    formatMetricValueWithUnit({
      isRaw: displayAsRaw,
      unit: metricUnit,
      value: metricValue
    }) || '';

  const warning = { label: warningLabel, values: warningThresholdLabels };
  const critical = { label: criticalLabel, values: criticalThresholdLabels };
  const thresholdFontSize = getThresholdFontSize({
    length: getThresholdLength(warning) + getThresholdLength(critical),
    min: minThresholds,
    // Without labels, the numbers take the room these leave.
    pref: canDisplayThresholdLabel ? prefThresholds : prefThresholds * 1.8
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
              length: getLength(value),
              thresholdFontSize: thresholds.enabled
                ? thresholdFontSize
                : undefined
            })
          }}
        >
          <Amount text={value} />
        </div>
        {thresholds.enabled && (
          <div
            className="flex gap-5 leading-normal"
            data-testid="single-metric-thresholds"
            style={{ fontSize: thresholdFontSize }}
          >
            <ThresholdText
              className="text-[var(--color-warning-main)]"
              {...warning}
            />
            <ThresholdText
              className="text-[var(--color-error-main)]"
              {...critical}
            />
          </div>
        )}
      </div>
    </div>
  );
};
