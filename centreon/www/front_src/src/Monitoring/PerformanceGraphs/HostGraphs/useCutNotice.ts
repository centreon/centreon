import { useTranslation } from 'react-i18next';

import {
  labelGraphMetricsCut,
  labelGraphMetricsMayBeCut
} from '../translatedLabels';
import type { HostGraph } from './models';

/**
 * What a graph, or its trends view, says when it draws only some of the metrics of its service; undefined when it draws
 * them all, or without a graph.
 */
const useCutNotice = (graph?: HostGraph): string | undefined => {
  const { t } = useTranslation();

  if (!graph) {
    return undefined;
  }
  if (graph.isCut) {
    return t(labelGraphMetricsMayBeCut, { count: graph.metrics.length });
  }

  return graph.metricCount > graph.metrics.length
    ? t(labelGraphMetricsCut, {
        count: graph.metrics.length,
        total: graph.metricCount
      })
    : undefined;
};

export default useCutNotice;
