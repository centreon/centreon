import { Typography, useTheme } from '@mui/material';

import { isNil } from 'ramda';
import type { ReactElement } from 'react';
import useResizeObserver from 'use-resize-observer';

import FluidTypography from '../../Typography/FluidTypography';
import type { LineChartData, Thresholds } from '../common/models';
import {
  formatMetricValueWithUnit,
  getMetricWithLatestData
} from '../common/timeSeries';
import { getColorFromDataAndTresholds } from '../common/utils';
import { useTextStyles } from './Text.styles';

// Bold digits average about 0.6em: `valueWidthBudget / length` cqi keeps the
// value within the width whatever its length.
const valueWidthBudget = 140;
// Leaves room for the line height (1.2) within the value's box.
const valueHeightRatio = 75;

const getValueFontSize = (text: string): string => {
  const widthRatio = (valueWidthBudget / Math.max(text.length, 1)).toFixed(2);

  return `clamp(10px, min(${widthRatio}cqi, ${valueHeightRatio}cqh), 150px)`;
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
  minThresholds
}: Props): ReactElement | null => {
  const theme = useTheme();
  const { classes, cx } = useTextStyles();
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

  return (
    <div className={classes.graphText} ref={ref}>
      <div className={classes.value} data-testid="single-metric-value">
        <Typography
          sx={{
            color,
            fontSize: getValueFontSize(value),
            fontWeight: 'bold',
            lineHeight: 1.2,
            textAlign: 'center',
            whiteSpace: 'nowrap'
          }}
          variant="h2"
        >
          {value}
        </Typography>
      </div>
      {thresholds.enabled && (
        <div className={classes.thresholds}>
          <FluidTypography
            containerClassName={cx(classes.thresholdLabel, classes.warning)}
            max="30px"
            min={minThresholds}
            pref={prefThresholds}
            text={`${warningLabel}${warningThresholdLabels.join(' - ')}`}
            variant="h5"
          />
          <FluidTypography
            containerClassName={cx(classes.thresholdLabel, classes.critical)}
            max="30px"
            min={minThresholds}
            pref={prefThresholds}
            text={`${criticalLabel}${criticalThresholdLabels.join(' - ')}`}
            variant="h5"
          />
        </div>
      )}
    </div>
  );
};
