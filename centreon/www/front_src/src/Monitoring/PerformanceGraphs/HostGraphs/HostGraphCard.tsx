import QueryStatsIcon from '@mui/icons-material/QueryStats';
import { Link, Paper, Skeleton } from '@mui/material';

import {
  type MouseEvent,
  type PointerEvent,
  type ReactElement,
  useId,
  useRef,
  useState
} from 'react';
import { useTranslation } from 'react-i18next';

import type { ChartInterval } from '../Chart/MetricsChart';
import type { GraphDisplay } from '../Display/models';
import type { Period } from '../period';
import { labelOpenTrendsOf } from '../translatedLabels';
import HostGraphChart from './HostGraphChart';
import type { HostGraph } from './models';
import useIsInView from './useIsInView';

/** Past this many pixels between pressing and releasing, the pointer dragged a zoom rather than clicked. */
const clickTolerance = 4;

interface Props {
  display: GraphDisplay;
  graph: HostGraph;
  /** Whether printing lets this graph draw, wherever it is on the page. */
  isAdmitted: boolean;
  isPrinting: boolean;
  onOpenTrends: (graph: HostGraph) => void;
  onZoom: (interval: ChartInterval) => void;
  period: Period;
}

/**
 * One graph of the host, under its service name, which opens its trends view; a click on the chart does too, while a
 * drag over it zooms every graph.
 *
 * The chart is only drawn once the card has come near the viewport, or printing lets it in, and then only follows the
 * period while it is there: a period chosen with dozens of graphs on the page redraws those in sight, the others as
 * they are scrolled to.
 */
const HostGraphCard = ({
  display,
  graph,
  isAdmitted,
  isPrinting,
  onOpenTrends,
  onZoom,
  period
}: Props): ReactElement => {
  const { t } = useTranslation();
  const titleId = useId();
  const [element, setElement] = useState<HTMLElement | null>(null);
  const isInView = useIsInView(element);
  const pressedAtRef = useRef<{ x: number; y: number } | null>(null);

  // stored during render, rather than in an effect, so that the chart sends its request in the same commit: printing
  // counts the pending requests right after letting graphs in
  const [shownPeriod, setShownPeriod] = useState<Period | null>(null);
  if ((isInView || isAdmitted) && shownPeriod !== period) {
    setShownPeriod(period);
  }

  const openTrends = (): void => onOpenTrends(graph);

  const pressChart = ({ clientX, clientY }: PointerEvent): void => {
    pressedAtRef.current = { x: clientX, y: clientY };
  };

  // only a click on the chart itself, not on its legend, and not the end of a drag
  const clickChart = ({ clientX, clientY, target }: MouseEvent): void => {
    const pressedAt = pressedAtRef.current;
    const isDrag =
      !pressedAt ||
      Math.abs(clientX - pressedAt.x) > clickTolerance ||
      Math.abs(clientY - pressedAt.y) > clickTolerance;
    if (isDrag || !(target instanceof Element) || !target.closest('svg')) {
      return;
    }
    openTrends();
  };

  return (
    <Paper
      aria-labelledby={titleId}
      className="flex min-w-0 flex-col gap-2 p-3 break-inside-avoid"
      component="article"
      ref={setElement}
      variant="outlined"
    >
      <Link
        aria-label={t(labelOpenTrendsOf, { name: graph.serviceName })}
        className="flex w-fit max-w-full items-center gap-1 text-left"
        component="button"
        onClick={openTrends}
        underline="hover"
        variant="subtitle1"
      >
        <span className="truncate" id={titleId}>
          {graph.serviceName}
        </span>
        <QueryStatsIcon className="print:hidden" fontSize="small" />
      </Link>
      {/* biome-ignore lint/a11y/noStaticElementInteractions: a mouse shortcut to the title button, which keyboard users reach */}
      {/* biome-ignore lint/a11y/useKeyWithClickEvents: the title button opens the trends view from the keyboard */}
      <div onClick={clickChart} onPointerDown={pressChart}>
        {shownPeriod ? (
          <HostGraphChart
            display={display}
            graph={graph}
            isPrinting={isPrinting}
            onZoom={onZoom}
            period={shownPeriod}
          />
        ) : (
          <Skeleton className="h-80" variant="rectangular" />
        )}
      </div>
    </Paper>
  );
};

export default HostGraphCard;
