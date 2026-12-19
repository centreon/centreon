import { Alert } from '@mui/material';

import { useAtomValue, useSetAtom } from 'jotai';
import {
  type ReactElement,
  useCallback,
  useLayoutEffect,
  useRef,
  useState
} from 'react';
import { useTranslation } from 'react-i18next';

import { hostGraphsColumnsAtom, periodAtom } from '../atoms';
import type { GraphDisplay } from '../Display/models';
import {
  isZoomed,
  type Period,
  type Range,
  resetZoom,
  type Zoom,
  zoomInto
} from '../period';
import { labelHostMetricsCut } from '../translatedLabels';
import HostGraphCard from './HostGraphCard';
import HostGraphsToolbar from './HostGraphsToolbar';
import { type HostGraph, maxHostGraphMetrics } from './models';

interface Props {
  display: GraphDisplay;
  graphs: Array<HostGraph>;
  /** While the trends view of one graph is shown: the graphs stay drawn, and scrolled where they were, for "Back". */
  hidden: boolean;
  /** How many metrics the host has, to tell when some were left out. */
  metricTotal: number;
  onOpenTrends: (graph: HostGraph) => void;
  period: Period;
}

/**
 * Every graph of the host, one under the other or two by two, over one period: zooming into any of them zooms them
 * all, and "Reset zoom" returns to the period before the first zoom.
 */
const HostGraphsView = ({
  display,
  graphs,
  hidden,
  metricTotal,
  onOpenTrends,
  period
}: Props): ReactElement => {
  const { t } = useTranslation();
  const setPeriod = useSetAtom(periodAtom);
  const columns = useAtomValue(hostGraphsColumnsAtom);
  const [zoom, setZoom] = useState<Zoom | null>(null);
  const [scrollElement, setScrollElement] = useState<HTMLDivElement | null>(
    null
  );
  const scrollTopRef = useRef(0);

  const zoomTo = useCallback(
    (range: Range): void => {
      const next = zoomInto({ current: period, range, zoom });
      setZoom(next);
      setPeriod(next.zoomed);
    },
    [period, zoom, setPeriod]
  );

  const reset = (): void => {
    if (zoom) {
      setPeriod(resetZoom(zoom));
    }
    setZoom(null);
  };

  // read when the trends open too: the scroll event of the last move may not have been dispatched yet
  const openTrends = useCallback(
    (graph: HostGraph): void => {
      if (scrollElement) {
        scrollTopRef.current = scrollElement.scrollTop;
      }
      onOpenTrends(graph);
    },
    [onOpenTrends, scrollElement]
  );

  // a hidden element loses its scroll position: it is put back on return from the trends view
  useLayoutEffect(() => {
    if (!hidden && scrollElement) {
      scrollElement.scrollTop = scrollTopRef.current;
    }
  }, [hidden, scrollElement]);

  return (
    <div className="flex min-h-0 flex-1 flex-col gap-4" hidden={hidden}>
      <HostGraphsToolbar
        onResetZoom={isZoomed({ period, zoom }) ? reset : undefined}
        period={period}
      />
      {metricTotal > maxHostGraphMetrics && (
        <Alert severity="info">
          {t(labelHostMetricsCut, {
            count: maxHostGraphMetrics,
            total: metricTotal
          })}
        </Alert>
      )}
      <div
        className="min-h-0 flex-1 overflow-y-auto pr-2"
        // a scroll event dispatched once hidden reads 0, which would overwrite the position to put back
        onScroll={({ currentTarget }): void => {
          if (!hidden) {
            scrollTopRef.current = currentTarget.scrollTop;
          }
        }}
        ref={setScrollElement}
      >
        <div
          className={`grid gap-4 ${columns === 2 ? 'grid-cols-2' : 'grid-cols-1'}`}
        >
          {graphs.map((graph) => (
            <HostGraphCard
              display={display}
              graph={graph}
              key={graph.performanceServiceId}
              onOpenTrends={openTrends}
              onZoom={zoomTo}
              period={period}
              scrollRoot={scrollElement}
            />
          ))}
        </div>
      </div>
    </div>
  );
};

export default HostGraphsView;
