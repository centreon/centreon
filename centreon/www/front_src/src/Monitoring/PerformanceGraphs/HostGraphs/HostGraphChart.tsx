import { Alert, Typography } from '@mui/material';

import { uniq } from 'ramda';
import {
  type MouseEvent,
  type PointerEvent,
  type ReactElement,
  useEffect,
  useMemo,
  useRef,
  useState
} from 'react';
import { useTranslation } from 'react-i18next';

import MetricsChart, { type ChartInterval } from '../Chart/MetricsChart';
import StatusBars from '../Chart/StatusBars';
import useDisplayedChartData from '../Chart/useDisplayedChartData';
import usePlotInsets from '../Chart/usePlotInsets';
import type { GraphDisplay } from '../Display/models';
import type { Period } from '../period';
import {
  labelGraphMetricsGone,
  labelGraphMetricsLeftOut
} from '../translatedLabels';
import type { HostGraph } from './models';

/**
 * Past this many pixels between pressing and releasing, the pointer dragged rather than clicked: below it, the zoom
 * LineChart applies on any move is ignored and the click opens the trends view; above it, the zoom applies and the
 * click does nothing.
 */
const clickTolerance = 4;

interface Props {
  display: GraphDisplay;
  graph: HostGraph;
  /** Draws the chart even out of the viewport. */
  isPrinting: boolean;
  onOpenTrends: () => void;
  onZoom: (interval: ChartInterval) => void;
  period: Period;
}

/**
 * The chart of one graph of the host and its status bar. Dragging over the chart zooms every graph, clicking it opens
 * the trends view; the zones that shift the period are left out, as they would take the click.
 *
 * A metric the API no longer draws for the user, deleted or no longer granted since the graphs were listed, is left
 * out and the others drawn again, with a notice: the API answers such a request with an error for the whole chart.
 */
const HostGraphChart = ({
  display,
  graph,
  isPrinting,
  onOpenTrends,
  onZoom,
  period
}: Props): ReactElement => {
  const { t } = useTranslation();
  const [droppedIds, setDroppedIds] = useState<Array<number>>([]);
  const metricIds = useMemo(
    () =>
      graph.metrics
        .map(({ id }) => id)
        .filter((id) => !droppedIds.includes(id)),
    [graph.metrics, droppedIds]
  );
  const [chartElement, setChartElement] = useState<HTMLDivElement | null>(null);
  const plotInsets = usePlotInsets(chartElement);
  const pressedAtRef = useRef<{ x: number; y: number } | null>(null);
  // a release without a press seen counts as a drag: nothing is opened, a zoom applies
  const hasDraggedRef = useRef(true);
  const { chartData, data, error, isLoading, missingMetricIds } =
    useDisplayedChartData({
      display,
      end: period.end,
      metricIds,
      // the metrics are not the selection of the page: they are dropped here
      reportsMissingMetrics: false,
      start: period.start
    });

  // keyed on a string, so that a new array of the same ids does not drop them again
  const missingKey = missingMetricIds.join(',');
  useEffect(() => {
    if (missingKey !== '') {
      setDroppedIds((current) =>
        uniq([...current, ...missingKey.split(',').map(Number)])
      );
    }
  }, [missingKey]);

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

  // the chart's own drawing only: its legend is HTML, the status bar is outside
  const click = ({ target }: MouseEvent): void => {
    if (
      !hasDraggedRef.current &&
      target instanceof Element &&
      target.closest('svg')
    ) {
      onOpenTrends();
    }
  };

  if (metricIds.length === 0) {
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
      {droppedIds.length > 0 && (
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
