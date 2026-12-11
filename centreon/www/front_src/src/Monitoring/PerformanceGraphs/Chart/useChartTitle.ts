import { useAtomValue } from 'jotai';
import { uniq } from 'ramda';
import { useTranslation } from 'react-i18next';

import { currentSavedGraphAtom, selectedMetricsAtom } from '../atoms';
import type { PerformanceData } from '../models';
import { labelMetaServices, labelMetricsOnHosts } from '../translatedLabels';
import { getChartTitle } from './toLineChartData';

/**
 * The title of the chart, also the default name when saving it or adding it to a dashboard: the name of the saved
 * graph on display, else "host · service" for the metrics of a single service, else how many metrics on how many
 * hosts.
 */
const useChartTitle = (data?: PerformanceData): string => {
  const { t } = useTranslation();
  const selectedMetrics = useAtomValue(selectedMetricsAtom);
  const savedGraph = useAtomValue(currentSavedGraphAtom);

  if (savedGraph) {
    return savedGraph.name;
  }

  const hostCount = uniq(selectedMetrics.map(({ hostId }) => hostId)).length;

  return (
    (data && getChartTitle(data, t(labelMetaServices))) ??
    t(labelMetricsOnHosts, {
      hosts: hostCount,
      metrics: selectedMetrics.length
    })
  );
};

export default useChartTitle;
