import { type LineChartData, useSnackbar } from '@centreon/ui';
import { userAtom } from '@centreon/ui-context';

import dayjs from 'dayjs';
import { useAtomValue, useSetAtom } from 'jotai';
import { useEffect, useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import type { Sampling } from '../api/endpoints';
import { deselectMetricsDerivedAtom, displayAtom } from '../atoms';
import {
  getBarSamplingInterval,
  getLineInterval,
  getMaxBars,
  getSeriesStyle,
  isBarType
} from '../Display/display';
import { mergeSampledData } from '../Display/mergeSampledData';
import type { SamplingInterval } from '../Display/models';
import type { PerformanceData } from '../models';
import { labelMetaServices, labelMetricsRemoved } from '../translatedLabels';
import { toLineChartData } from './toLineChartData';
import useChartData from './useChartData';

interface Props {
  end?: string;
  metricIds: Array<number>;
  /** Whether this chart drops and tells the metrics no longer available: one chart of a view does. */
  reportsMissingMetrics?: boolean;
  start?: string;
}

interface DisplayedChartData {
  /** The interval of the bars, when some curves are bars. */
  barInterval?: SamplingInterval;
  chartData?: LineChartData;
  data?: PerformanceData;
  /** Why the chart could not be drawn. */
  error?: string;
  /** Whether some curves are lines or areas. */
  hasLines: boolean;
  isLoading: boolean;
  lineInterval: SamplingInterval;
}

/**
 * The series of the chart, each sampled as its style asks: lines and areas at their interval, as stored by default,
 * bars at theirs. Both are asked for separately when the intervals differ, then drawn on one time axis.
 */
const useDisplayedChartData = ({
  metricIds,
  start,
  end,
  reportsMissingMetrics = true
}: Props): DisplayedChartData => {
  const { t } = useTranslation();
  const { showWarningMessage } = useSnackbar();
  const deselectMetrics = useSetAtom(deselectMetricsDerivedAtom);
  const display = useAtomValue(displayAtom);
  const { timezone } = useAtomValue(userAtom);
  const periodSeconds = start && end ? dayjs(end).diff(start, 'second') : 0;

  const barIds = metricIds.filter((id) =>
    isBarType(getSeriesStyle(display, id).type)
  );
  const lineIds = metricIds.filter((id) => !barIds.includes(id));
  const lineInterval = getLineInterval(display, periodSeconds);
  const barInterval =
    barIds.length > 0
      ? getBarSamplingInterval(
          display,
          periodSeconds,
          getMaxBars(window.innerWidth)
        )
      : undefined;
  // one request is enough when lines and bars share an interval, or when every curve is a bar
  const isSingleRequest =
    !barInterval || barInterval === lineInterval || lineIds.length === 0;
  const firstInterval = isSingleRequest
    ? (barInterval ?? lineInterval)
    : lineInterval;
  const { aggregation } = display;

  const firstSampling = useMemo<Sampling>(
    () => ({ aggregation, interval: firstInterval, timezone }),
    [aggregation, firstInterval, timezone]
  );
  const barSampling = useMemo<Sampling>(
    () => ({ aggregation, interval: barInterval ?? 'auto', timezone }),
    [aggregation, barInterval, timezone]
  );

  const lines = useChartData({
    end,
    metricIds: isSingleRequest ? metricIds : lineIds,
    sampling: firstSampling,
    start
  });
  const bars = useChartData({
    end,
    metricIds: isSingleRequest ? [] : barIds,
    sampling: barSampling,
    start
  });

  // A metric deleted, or no longer granted, since it was selected: the others are still drawn. Lines and bars are
  // asked for apart: their missing metrics are dropped and told once.
  const missingMetricIds = [
    ...new Set([...lines.missingMetricIds, ...bars.missingMetricIds])
  ];
  const missingKey = missingMetricIds.join(',');
  useEffect(() => {
    if (!reportsMissingMetrics || missingKey === '') {
      return;
    }
    deselectMetrics(missingKey.split(',').map(Number));
    showWarningMessage(t(labelMetricsRemoved));
  }, [
    missingKey,
    reportsMissingMetrics,
    deselectMetrics,
    showWarningMessage,
    t
  ]);

  const linesData = lines.data;
  const barsData = bars.data;
  const data = useMemo(
    () =>
      isSingleRequest
        ? linesData
        : linesData && barsData
          ? mergeSampledData({ bars: barsData, lines: linesData, metricIds })
          : undefined,
    [isSingleRequest, linesData, barsData, metricIds]
  );
  const chartData = useMemo(
    () => (data ? toLineChartData(data, t(labelMetaServices)) : undefined),
    [data, t]
  );

  return {
    barInterval,
    chartData,
    data,
    error: lines.error ?? bars.error,
    hasLines: lineIds.length > 0,
    isLoading: lines.isLoading || bars.isLoading,
    lineInterval
  };
};

export default useDisplayedChartData;
