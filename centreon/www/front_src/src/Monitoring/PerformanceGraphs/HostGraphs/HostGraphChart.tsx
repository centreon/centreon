import { Alert, Typography } from '@mui/material';

import {
  type MouseEvent,
  type PointerEvent,
  type ReactElement,
  useRef,
  useState
} from 'react';
import { useTranslation } from 'react-i18next';

import MetricsChart, { type ChartInterval } from '../Chart/MetricsChart';
import StatusBars from '../Chart/StatusBars';
import usePlotInsets from '../Chart/usePlotInsets';
import type { GraphDisplay } from '../Display/models';
import type { Period } from '../period';
import {
  labelGraphMetricsGone,
  labelGraphMetricsLeftOut
} from '../translatedLabels';
import type { HostGraphData } from './useHostGraphData';

/** Pixels the pointer may move between press and release and still click: LineChart would zoom on any move. */
const clickTolerance = 4;

/** The overlay LineChart (@centreon/ui) draws over its plot to zoom and show the tooltip: the part a click opens from. */
const plotSelector = '[data-testid="graph-interaction-zone"]';

interface Props {
  /** The series of the graph, which its card fetches. */
  chart: HostGraphData;
  display: GraphDisplay;
  onOpenTrends: () => void;
  onZoom: (interval: ChartInterval) => void;
  period: Period;
}

/**
 * The chart of one graph and its status bar: a drag zooms every graph, a click opens the trends view. No time shift
 * zones, as they would take the click.
 */
const HostGraphChart = ({
  chart: {
    chartData,
    data,
    error,
    hasDroppedMetrics,
    isLoading,
    metrics,
    refetch
  },
  display,
  onOpenTrends,
  onZoom,
  period
}: Props): ReactElement => {
  const { t } = useTranslation();
  const [chartElement, setChartElement] = useState<HTMLDivElement | null>(null);
  const plotInsets = usePlotInsets(chartElement);
  const pressedAtRef = useRef<{ x: number; y: number } | null>(null);
  // a release without a press seen counts as a drag: nothing is opened, a zoom applies
  const hasDraggedRef = useRef(true);

  const press = ({ clientX, clientY }: PointerEvent): void => {
    pressedAtRef.current = { x: clientX, y: clientY };
    hasDraggedRef.current = false;
  };

  // pointerup comes before the mouseup LineChart zooms on, and before the click
  const release = ({ clientX, clientY }: PointerEvent): void => {
    const pressedAt = pressedAtRef.current;
    hasDraggedRef.current =
      !pressedAt ||
      Math.abs(clientX - pressedAt.x) > clickTolerance ||
      Math.abs(clientY - pressedAt.y) > clickTolerance;
  };

  const zoom = (interval: ChartInterval): void => {
    if (hasDraggedRef.current) {
      onZoom(interval);
    }
  };

  // opens only from the plot of a drawn chart: not its axes, its legend, or the error shown in its place
  const click = ({ target }: MouseEvent): void => {
    if (
      !hasDraggedRef.current &&
      !error &&
      chartData &&
      target instanceof Element &&
      target.closest(plotSelector)
    ) {
      onOpenTrends();
    }
  };

  if (metrics.length === 0) {
    return (
      <div className="flex h-80 items-center justify-center">
        <Typography color="text.secondary" variant="body2">
          {t(labelGraphMetricsGone)}
        </Typography>
      </div>
    );
  }

  return (
    <>
      {hasDroppedMetrics && (
        <Alert className="py-0" severity="info">
          {t(labelGraphMetricsLeftOut)}
        </Alert>
      )}
      {/* biome-ignore lint/a11y/noStaticElementInteractions: a mouse shortcut to the title button, which keyboard users reach */}
      {/* biome-ignore lint/a11y/useKeyWithClickEvents: the title button opens the trends view from the keyboard */}
      <div
        className="h-80"
        onClick={click}
        onPointerDown={press}
        onPointerUp={release}
        ref={setChartElement}
      >
        <MetricsChart
          chartData={chartData}
          data={data}
          display={display}
          end={period.end}
          error={error}
          hasTimeShiftZones={false}
          isLoading={isLoading}
          onIntervalChange={zoom}
          onRetry={refetch}
          showThresholds={display.showThresholds}
          start={period.start}
        />
      </div>
      <StatusBars
        end={period.end}
        metrics={metrics}
        plotInsets={plotInsets}
        start={period.start}
      />
    </>
  );
};

export default HostGraphChart;
