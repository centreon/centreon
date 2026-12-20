import SaveAltIcon from '@mui/icons-material/SaveAlt';
import { Link, Paper, Skeleton, Typography } from '@mui/material';

import { IconButton, useSnackbar } from '@centreon/ui';

import { type ReactElement, useId, useState } from 'react';
import { useTranslation } from 'react-i18next';

import type { ChartInterval } from '../Chart/MetricsChart';
import type { GraphDisplay } from '../Display/models';
import { toHostLabel } from '../models';
import type { Period } from '../period';
import {
  labelCsvExportCut,
  labelCsvExportFailed,
  labelExportToCsv,
  labelMetaServices,
  labelOpenTrendsOf
} from '../translatedLabels';
import { canExportCsv, toCsv, toCsvFileName } from './csv';
import downloadFile from './downloadFile';
import HostGraphChart from './HostGraphChart';
import type { HostGraph } from './models';
import useCutNotice from './useCutNotice';
import useHostGraphData from './useHostGraphData';
import useIsInView from './useIsInView';

interface Props {
  display: GraphDisplay;
  graph: HostGraph;
  onOpenTrends: (graph: HostGraph) => void;
  onZoom: (interval: ChartInterval) => void;
  period: Period;
  /** The element the graphs scroll in, which tells when this one comes near the visible area. */
  scrollRoot: Element | null;
}

/**
 * One graph of the host under its service name. It fetches once near the visible area, then follows the period only
 * while there: a new period over dozens of graphs redraws those in sight, the others when scrolled to.
 */
const HostGraphCard = ({
  display,
  graph,
  onOpenTrends,
  onZoom,
  period,
  scrollRoot
}: Props): ReactElement => {
  const { t } = useTranslation();
  const { showErrorMessage, showWarningMessage } = useSnackbar();
  const titleId = useId();
  const [element, setElement] = useState<HTMLElement | null>(null);
  const isInView = useIsInView({ element, root: scrollRoot });

  const [shownPeriod, setShownPeriod] = useState<Period | null>(null);
  if (isInView && shownPeriod !== period) {
    setShownPeriod(period);
  }
  const chart = useHostGraphData({ display, graph, period: shownPeriod });
  const { chartData } = chart;
  const canExport = canExportCsv(chart);
  const cutNotice = useCutNotice(graph);

  const openTrends = (): void => onOpenTrends(graph);

  const exportCsv = (): void => {
    if (!chartData || !shownPeriod) {
      return;
    }
    try {
      downloadFile({
        content: toCsv(chartData),
        fileName: toCsvFileName({
          end: shownPeriod.end,
          hostName: toHostLabel(graph.hostName, t(labelMetaServices)),
          serviceName: graph.serviceName,
          start: shownPeriod.start
        }),
        type: 'text/csv;charset=utf-8'
      });
      if (cutNotice) {
        showWarningMessage(t(labelCsvExportCut));
      }
    } catch (error) {
      // biome-ignore lint/suspicious/noConsole: logged for whoever reports the failure
      console.error(error);
      showErrorMessage(t(labelCsvExportFailed));
    }
  };

  return (
    <Paper
      aria-labelledby={titleId}
      className="flex min-w-0 flex-col gap-2 p-3"
      component="article"
      ref={setElement}
      variant="outlined"
    >
      <div className="flex items-center justify-between gap-2">
        <Link
          aria-label={t(labelOpenTrendsOf, {
            // React escapes the attribute: i18next escaping it too would show "&#x2F;" for a "/" in the name
            interpolation: { escapeValue: false },
            name: graph.serviceName
          })}
          className="flex min-w-0 text-left"
          component="button"
          onClick={openTrends}
          underline="hover"
          variant="subtitle1"
        >
          <span className="truncate" id={titleId}>
            {graph.serviceName}
          </span>
        </Link>
        {/* otherwise IconButton derives its id and test id from its label, the same on every card */}
        <IconButton
          ariaLabel={t(labelExportToCsv)}
          dataTestid={`export-csv-${graph.performanceServiceId}`}
          disabled={!canExport}
          id={`export-csv-${graph.performanceServiceId}`}
          onClick={exportCsv}
          size="small"
          title={t(labelExportToCsv)}
        >
          <SaveAltIcon fontSize="small" />
        </IconButton>
      </div>
      {cutNotice && (
        <Typography color="text.secondary" variant="caption">
          {cutNotice}
        </Typography>
      )}
      {shownPeriod ? (
        <HostGraphChart
          chart={chart}
          display={display}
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
