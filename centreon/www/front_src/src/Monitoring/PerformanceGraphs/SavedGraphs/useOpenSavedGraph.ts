import { useSnackbar } from '@centreon/ui';

import { useSetAtom } from 'jotai';
import { useTranslation } from 'react-i18next';

import { fetchMetricsByIds, MetricsRequestError } from '../api/fetchMetrics';
import {
  currentSavedGraphAtom,
  displayAtom,
  isSavedGraphCompleteAtom,
  isTrendsViewAtom,
  periodAtom,
  replaceSelectionDerivedAtom
} from '../atoms';
import { defaultDisplay } from '../Display/models';
import type { SavedGraph } from '../models';
import {
  labelMetricsNoLongerAvailable,
  labelSomethingWentWrong
} from '../translatedLabels';
import { getSavedGraphPeriod } from './savedGraphState';

/**
 * Draws a saved graph: its metrics are looked up again, and the ones the user
 * may no longer see are left out, with a warning.
 */
const useOpenSavedGraph = (): ((graph: SavedGraph) => Promise<void>) => {
  const { t } = useTranslation();
  const { showWarningMessage, showErrorMessage } = useSnackbar();
  const replaceSelection = useSetAtom(replaceSelectionDerivedAtom);
  const setPeriod = useSetAtom(periodAtom);
  const setCurrentSavedGraph = useSetAtom(currentSavedGraphAtom);
  const setIsTrendsView = useSetAtom(isTrendsViewAtom);
  const setIsSavedGraphComplete = useSetAtom(isSavedGraphCompleteAtom);
  const setDisplay = useSetAtom(displayAtom);

  return async (graph: SavedGraph): Promise<void> => {
    try {
      const metrics = await fetchMetricsByIds(graph.metricIds);

      const missing = graph.metricIds.length - metrics.length;

      replaceSelection(metrics);
      setPeriod(getSavedGraphPeriod(graph));
      setDisplay(graph.display ?? defaultDisplay);
      setCurrentSavedGraph(graph);
      setIsSavedGraphComplete(missing === 0);
      setIsTrendsView(false);

      if (missing > 0) {
        showWarningMessage(
          t(labelMetricsNoLongerAvailable, { count: missing })
        );
      }
    } catch (error) {
      // the API tells why the metrics could not be listed; anything else is a bug
      if (error instanceof MetricsRequestError) {
        showErrorMessage(error.message);

        return;
      }
      // biome-ignore lint/suspicious/noConsole: a bug, logged for whoever reports it
      console.error(error);
      showErrorMessage(t(labelSomethingWentWrong));
    }
  };
};

export default useOpenSavedGraph;
