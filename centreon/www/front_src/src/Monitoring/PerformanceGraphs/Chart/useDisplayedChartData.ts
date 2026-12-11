import type { LineChartData } from '@centreon/ui';
import { userAtom } from '@centreon/ui-context';

import dayjs from 'dayjs';
import { useAtomValue } from 'jotai';
import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import type { Sampling } from '../api/endpoints';
import { displayAtom } from '../atoms';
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
import { labelMetaServices } from '../translatedLabels';
import { toLineChartData } from './toLineChartData';
import useChartData from './useChartData';

interface Props {
  end?: string;
  metricIds: Array<number>;
  start?: string;
}

interface DisplayedChartData {
  /** The interval of the bars, when some curves are bars. */
  barInterval?: SamplingInterval;
  chartData?: LineChartData;
  data?: PerformanceData;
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
  end
}: Props): DisplayedChartData => {
  const { t } = useTranslation();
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
    hasLines: lineIds.length > 0,
    isLoading: lines.isLoading || bars.isLoading,
    lineInterval
  };
};

export default useDisplayedChartData;
