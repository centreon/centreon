import QueryStatsIcon from '@mui/icons-material/QueryStats';
import { Link, Paper, Skeleton, Typography } from '@mui/material';

import { type ReactElement, useId, useState } from 'react';
import { useTranslation } from 'react-i18next';

import type { ChartInterval } from '../Chart/MetricsChart';
import type { GraphDisplay } from '../Display/models';
import type { Period } from '../period';
import { labelGraphMetricsCut, labelOpenTrendsOf } from '../translatedLabels';
import HostGraphChart from './HostGraphChart';
import type { HostGraph } from './models';
import useIsInView from './useIsInView';

interface Props {
  display: GraphDisplay;
  graph: HostGraph;
  /** Whether printing lets this graph draw, wherever it is on the page. */
  isAdmitted: boolean;
  isPrinting: boolean;
  onOpenTrends: (graph: HostGraph) => void;
  onZoom: (interval: ChartInterval) => void;
  period: Period;
  /** The element the graphs scroll in, which tells when this one comes near the visible area. */
  scrollRoot: Element | null;
}

/**
 * One graph of the host, under its service name, which opens its trends view.
 *
 * The chart is only drawn once the card has come near the visible area, or printing lets it in, and then only follows
 * the period while it is there: a period chosen with dozens of graphs on the page redraws those in sight, the others
 * as they are scrolled to.
 */
const HostGraphCard = ({
  display,
  graph,
  isAdmitted,
  isPrinting,
  onOpenTrends,
  onZoom,
  period,
  scrollRoot
}: Props): ReactElement => {
  const { t } = useTranslation();
  const titleId = useId();
  const [element, setElement] = useState<HTMLElement | null>(null);
  const isInView = useIsInView({ element, root: scrollRoot });

  // stored during render, rather than in an effect, so that the chart sends its request in the same commit: printing
  // counts the pending requests right after letting graphs in
  const [shownPeriod, setShownPeriod] = useState<Period | null>(null);
  if ((isInView || isAdmitted) && shownPeriod !== period) {
    setShownPeriod(period);
  }

  const openTrends = (): void => onOpenTrends(graph);

  return (
    <Paper
      aria-labelledby={titleId}
      className="flex min-w-0 flex-col gap-2 p-3 break-inside-avoid"
      component="article"
      ref={setElement}
      variant="outlined"
    >
      <Link
        aria-label={t(labelOpenTrendsOf, {
          // React escapes the attribute: i18next escaping it too would show "&#x2F;" for a "/" in the name
          interpolation: { escapeValue: false },
          name: graph.serviceName
        })}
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
      {graph.metricCount > graph.metrics.length && (
        <Typography color="text.secondary" variant="caption">
          {t(labelGraphMetricsCut, {
            count: graph.metrics.length,
            total: graph.metricCount
          })}
        </Typography>
      )}
      {shownPeriod ? (
        <HostGraphChart
          display={display}
          graph={graph}
          isPrinting={isPrinting}
          onOpenTrends={openTrends}
          onZoom={onZoom}
          period={shownPeriod}
        />
      ) : (
        <Skeleton className="h-80" variant="rectangular" />
      )}
    </Paper>
  );
};

export default HostGraphCard;
