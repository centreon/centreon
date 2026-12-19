import { useTheme } from '@mui/material';

import {
  formatMetricValueWithUnit,
  getColorFromDataAndTresholds,
  getMetricWithLatestData,
  type LineChartData,
  ParentSize,
  type Thresholds
} from '@centreon/ui';

import { head, isEmpty, isNil, reject } from 'ramda';
import type { ReactElement } from 'react';

import MetricHistoryChart from './MetricHistoryChart';
import {
  canDisplayBoundaries,
  getValueDomain,
  getValueFontSize
} from './utils';

interface Props {
  baseColor?: string;
  data?: LineChartData;
  displayAsRaw?: boolean;
  history?: LineChartData;
  thresholds: Thresholds;
}

// The current value written large over the graph of its recent values. The
// graph takes the colour the other display types give the value.
const TextWithGraph = ({
  baseColor,
  data,
  displayAsRaw,
  history,
  thresholds
}: Props): ReactElement | null => {
  const theme = useTheme();

  if (isNil(data)) {
    return null;
  }

  const metric = getMetricWithLatestData(data);
  const value = metric?.data[0] ?? 0;
  const unit = metric?.unit ?? '';

  const color = getColorFromDataAndTresholds({
    baseColor,
    data: value,
    theme,
    thresholds
  });

  const formattedValue =
    formatMetricValueWithUnit({ isRaw: displayAsRaw, unit, value }) || '';

  const historyValues = reject(
    isNil,
    head(history?.metrics ?? [])?.data ?? []
  ) as Array<number>;
  const hasHistory = !isEmpty(historyValues);
  const [lowest, highest] = getValueDomain(historyValues);

  const formatBoundary = (boundary: number): string =>
    formatMetricValueWithUnit({ isRaw: displayAsRaw, unit, value: boundary }) ||
    '';

  return (
    <ParentSize>
      {({ height, width }) => (
        <div className="relative h-full w-full overflow-hidden">
          {history && hasHistory && width > 0 && height > 0 && (
            <MetricHistoryChart
              color={color}
              displayAsRaw={displayAsRaw}
              domain={[lowest, highest]}
              height={height}
              history={history}
              unit={unit}
              width={width}
            />
          )}
          {hasHistory && canDisplayBoundaries({ height, width }) && (
            <>
              <span className="pointer-events-none absolute left-2 top-1 text-xs text-text-secondary">
                {formatBoundary(highest)}
              </span>
              <span className="pointer-events-none absolute bottom-1 left-2 text-xs text-text-secondary">
                {formatBoundary(lowest)}
              </span>
            </>
          )}
          <div className="pointer-events-none absolute inset-0 flex items-center justify-center">
            <p
              className="font-bold leading-none text-text-primary"
              style={{
                fontSize: getValueFontSize({
                  height,
                  text: formattedValue,
                  width
                })
              }}
            >
              {formattedValue}
            </p>
          </div>
        </div>
      )}
    </ParentSize>
  );
};

export default TextWithGraph;
