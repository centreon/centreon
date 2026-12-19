import type { LineChartData } from '@centreon/ui';

import { useMemo } from 'react';

import useDisplayedChartData from '../Chart/useDisplayedChartData';
import useDroppedMetrics from '../Chart/useDroppedMetrics';
import type { GraphDisplay } from '../Display/models';
import type { PerformanceData, PerformanceMetric } from '../models';
import type { Period } from '../period';
import type { HostGraph } from './models';

export interface HostGraphData {
  chartData?: LineChartData;
  data?: PerformanceData;
  error?: string;
  /** Whether some metrics were left out because the API no longer serves them. */
  hasDroppedMetrics: boolean;
  isLoading: boolean;
  /** The metrics drawn: those of the graph the API still serves. */
  metrics: Array<PerformanceMetric>;
}

/** The series of one graph of the host over the period it shows; nothing is asked for before it has one. */
const useHostGraphData = ({
  display,
  graph,
  period
}: {
  display: GraphDisplay;
  graph: HostGraph;
  period: Period | null;
}): HostGraphData => {
  const { drop, hasDropped, metrics } = useDroppedMetrics(graph.metrics);
  const metricIds = useMemo(() => metrics.map(({ id }) => id), [metrics]);
  const { chartData, data, error, isLoading } = useDisplayedChartData({
    display,
    end: period?.end,
    metricIds,
    onMissingMetrics: drop,
    reportsMissingMetrics: false,
    start: period?.start
  });

  return {
    chartData,
    data,
    error,
    hasDroppedMetrics: hasDropped,
    isLoading,
    metrics
  };
};

export default useHostGraphData;
