import { type ReactElement, useMemo, useState } from 'react';

import MetricsChart, { type ChartInterval } from '../Chart/MetricsChart';
import StatusBars from '../Chart/StatusBars';
import useDisplayedChartData from '../Chart/useDisplayedChartData';
import usePlotInsets from '../Chart/usePlotInsets';
import type { GraphDisplay } from '../Display/models';
import type { Period } from '../period';
import type { HostGraph } from './models';

interface Props {
  display: GraphDisplay;
  graph: HostGraph;
  /** Draws the chart even out of the viewport. */
  isPrinting: boolean;
  onZoom: (interval: ChartInterval) => void;
  period: Period;
}

/**
 * The chart of one graph of the host and its status bar. Dragging over it zooms every graph; the zones that shift the
 * period are left out, since a click on the chart opens the trends view.
 */
const HostGraphChart = ({
  display,
  graph,
  isPrinting,
  onZoom,
  period
}: Props): ReactElement => {
  const metricIds = useMemo(
    () => graph.metrics.map(({ id }) => id),
    [graph.metrics]
  );
  const [chartElement, setChartElement] = useState<HTMLDivElement | null>(null);
  const plotInsets = usePlotInsets(chartElement);
  const { chartData, data, error, isLoading } = useDisplayedChartData({
    display,
    end: period.end,
    metricIds,
    // the metrics are not the selection of the page: there is nothing to deselect
    reportsMissingMetrics: false,
    start: period.start
  });

  return (
    <>
      <div className="h-80" ref={setChartElement}>
        <MetricsChart
          chartData={chartData}
          data={data}
          display={display}
          end={period.end}
          error={error}
          hasTimeShiftZones={false}
          isLoading={isLoading}
          onIntervalChange={onZoom}
          showThresholds={display.showThresholds}
          skipIntersectionObserver={isPrinting}
          start={period.start}
        />
      </div>
      <StatusBars
        end={period.end}
        metrics={graph.metrics}
        plotInsets={plotInsets}
        start={period.start}
      />
    </>
  );
};

export default HostGraphChart;
