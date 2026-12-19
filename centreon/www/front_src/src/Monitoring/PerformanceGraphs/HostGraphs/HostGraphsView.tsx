import { Alert } from '@mui/material';

import { useAtom, useAtomValue } from 'jotai';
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
import ExportProgress from './ExportProgress';
import HostGraphCard from './HostGraphCard';
import HostGraphsToolbar from './HostGraphsToolbar';
import {
  type HostGraph,
  maxHostGraphMetrics,
  printRootAttribute
} from './models';
import PrintHeader from './PrintHeader';
import PrintStyles from './PrintStyles';
import usePrintExport from './usePrintExport';

interface Props {
  display: GraphDisplay;
  graphs: Array<HostGraph>;
  /** While the trends view of one graph is shown: the graphs stay drawn, and scrolled where they were, for "Back". */
  hidden: boolean;
  hostLabel: string;
  /** How many metrics the host has, to tell when some were left out. */
  metricTotal: number;
  onOpenTrends: (graph: HostGraph) => void;
  period: Period;
}

/**
 * Every graph of the host, one under the other or two by two, over one period: zooming into any of them zooms them
 * all, and "Reset zoom" returns to the period before the first zoom. "Export to PDF" prints them, with a header saying
 * which host and period.
 */
const HostGraphsView = ({
  display,
  graphs,
  hidden,
  hostLabel,
  metricTotal,
  onOpenTrends,
  period
}: Props): ReactElement => {
  const { t } = useTranslation();
  const [, setPeriod] = useAtom(periodAtom);
  const columns = useAtomValue(hostGraphsColumnsAtom);
  const [zoom, setZoom] = useState<Zoom | null>(null);
  const print = usePrintExport({ graphCount: graphs.length });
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

  // a hidden element loses its scroll position: it is put back on return from the trends view
  useLayoutEffect(() => {
    if (!hidden && scrollElement) {
      scrollElement.scrollTop = scrollTopRef.current;
    }
  }, [hidden, scrollElement]);

  return (
    <div className="flex min-h-0 flex-1 flex-col gap-4" hidden={hidden}>
      {/* the trends view prints as any page: these rules would leave it blank */}
      {!hidden && <PrintStyles />}
      <HostGraphsToolbar
        isExporting={print.isPreparing}
        onExport={print.start}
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
        onScroll={({ currentTarget }): void => {
          scrollTopRef.current = currentTarget.scrollTop;
        }}
        ref={setScrollElement}
      >
        {/* at the width of a printed page while preparing: each chart is drawn at its printed size */}
        <div
          {...{ [printRootAttribute]: '' }}
          className={print.isPreparing ? 'max-w-4xl' : undefined}
        >
          <PrintHeader
            hostLabel={hostLabel}
            isExporting={print.isPreparing}
            period={period}
          />
          <div
            className={`grid gap-4 ${columns === 2 ? 'grid-cols-2' : 'grid-cols-1'}`}
          >
            {graphs.map((graph, index) => (
              <HostGraphCard
                display={display}
                graph={graph}
                isAdmitted={print.isPreparing && index < print.admittedCount}
                isPrinting={print.isPreparing}
                key={graph.performanceServiceId}
                onOpenTrends={onOpenTrends}
                onZoom={zoomTo}
                period={period}
                scrollRoot={scrollElement}
              />
            ))}
          </div>
        </div>
      </div>
      {print.isPreparing && (
        <ExportProgress
          count={print.drawnCount}
          onCancel={print.cancel}
          total={graphs.length}
        />
      )}
    </div>
  );
};

export default HostGraphsView;
