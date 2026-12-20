import { type LineChartData, useSnackbar } from '@centreon/ui';
import { userAtom } from '@centreon/ui-context';

import dayjs from 'dayjs';
import { useAtomValue, useSetAtom } from 'jotai';
import { useEffect, useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import type { Sampling } from '../api/endpoints';
import { deselectMetricsDerivedAtom } from '../atoms';
import {
  getBarSamplingInterval,
  getLineInterval,
  getMaxBars,
  getSeriesStyle,
  isBarType
} from '../Display/display';
import { mergeSampledData } from '../Display/mergeSampledData';
import type { GraphDisplay, SamplingInterval } from '../Display/models';
import type { PerformanceData } from '../models';
import { labelMetaServices, labelMetricsRemoved } from '../translatedLabels';
import { toLineChartData } from './toLineChartData';
import useChartData from './useChartData';

interface Props {
  /** How the curves are drawn and sampled. */
  display: GraphDisplay;
  end?: string;
  metricIds: Array<number>;
  /** Called with the metrics the API no longer serves, for a caller that leaves them out itself (useDroppedMetrics). */
  onMissingMetrics?: (ids: Array<number>) => void;
  /**
   * Whether this chart deselects the metrics no longer available from the selection of the page and tells the user;
   * only one chart of a view should, or the trends view would warn four times.
   */
  reportsMissingMetrics?: boolean;
  start?: string;
}

interface DisplayedChartData {
  /** The interval of the bars, when some curves are bars; always a fixed one. */
  barInterval?: SamplingInterval;
  chartData?: LineChartData;
  data?: PerformanceData;
  /** Why the chart could not be drawn. */
  error?: string;
  /** Whether some curves are lines or areas, to say which interval applies to them. */
  hasLines: boolean;
  isLoading: boolean;
  /** The interval of the lines and areas; 'auto' draws them as stored. */
  lineInterval: SamplingInterval;
  /** Asks again for the series whose request failed, for a "Retry" button. */
  refetch: () => void;
}

/**
 * The series of the chart, each sampled as its style asks, ready for LineChart. Lines and areas use the display
 * interval, as stored by default; bars always need a fixed interval, since one bar per stored point would be too thin
 * to read. When both intervals differ, lines and bars are two requests, merged onto the time axis of the lines because
 * LineChart draws every curve on one axis. Metrics the API no longer serves go to `onMissingMetrics` and, with
 * `reportsMissingMetrics`, are deselected and told once.
 */
const useDisplayedChartData = ({
  display,
  metricIds,
  start,
  end,
  onMissingMetrics,
  reportsMissingMetrics = true
}: Props): DisplayedChartData => {
  const { t } = useTranslation();
  const { showWarningMessage } = useSnackbar();
  const deselectMetrics = useSetAtom(deselectMetricsDerivedAtom);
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
          // The window rather than the chart width: the interval decides the request, so it is needed before the
          // chart is drawn, and the display menu must name the same interval.
          getMaxBars(window.innerWidth)
        )
      : undefined;
  // One request is enough when there are no bars, when lines and bars share an interval, or when every curve is a bar.
  // The second useChartData then gets no metric and sends nothing.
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

  // lines and bars may both report a missing metric: merged and keyed on a string, it is reported once, not on each
  // new array
  const missingKey = [
    ...new Set([...lines.missingMetricIds, ...bars.missingMetricIds])
  ].join(',');
  useEffect(() => {
    if (missingKey === '') {
      return;
    }
    const ids = missingKey.split(',').map(Number);
    onMissingMetrics?.(ids);
    if (reportsMissingMetrics) {
      deselectMetrics(ids);
      showWarningMessage(t(labelMetricsRemoved));
    }
  }, [
    missingKey,
    onMissingMetrics,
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
    lineInterval,
    refetch: (): void => {
      lines.refetch();
      bars.refetch();
    }
  };
};

export default useDisplayedChartData;
