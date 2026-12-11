import { useFetchQuery, useSnackbar } from '@centreon/ui';

import { useSetAtom } from 'jotai';
import { useEffect } from 'react';
import { useTranslation } from 'react-i18next';

import {
  dataEndpoint,
  getDataEndpoint,
  performanceBaseEndpoint,
  type Sampling
} from '../api/endpoints';
import { deselectMetricsDerivedAtom } from '../atoms';
import type { PerformanceData } from '../models';
import { labelMetricsRemoved } from '../translatedLabels';

/** The ids the API reports in "[metric_id] Metrics not found: 12, 13." */
export const getMissingMetricIds = (message?: string): Array<number> => {
  const ids = /Metrics not found: ([\d, ]+)\./.exec(message ?? '')?.[1];

  return ids ? ids.split(',').map((id) => Number(id.trim())) : [];
};

interface Props {
  end?: string;
  metricIds: Array<number>;
  /** Absent or 'auto', the data is drawn as stored. */
  sampling?: Sampling;
  start?: string;
}

interface ChartData {
  data?: PerformanceData;
  isLoading: boolean;
}

/** The series of the given metrics over a period, sampled as asked; nothing is asked for without a metric. */
const useChartData = ({
  metricIds,
  start,
  end,
  sampling
}: Props): ChartData => {
  const canDraw = metricIds.length > 0 && Boolean(start) && Boolean(end);

  const { t } = useTranslation();
  const { showErrorMessage, showWarningMessage } = useSnackbar();
  const deselectMetrics = useSetAtom(deselectMetricsDerivedAtom);

  const { data, error, isLoading, isFetching } = useFetchQuery<PerformanceData>(
    {
      baseEndpoint: performanceBaseEndpoint,
      getEndpoint: () =>
        getDataEndpoint({
          end: end ?? '',
          metricIds,
          sampling,
          start: start ?? ''
        }),
      getQueryKey: () => [dataEndpoint, metricIds, start, end, sampling],
      httpCodesBypassErrorSnackbar: [422],
      queryOptions: {
        enabled: canDraw,
        placeholderData: (previous) => previous
      }
    }
  );

  // A metric deleted, or no longer granted, since it was selected: the others are still drawn. Any other refusal
  // is told; other errors are told by the request itself.
  const missingMetricIds = getMissingMetricIds(error?.message);
  useEffect(() => {
    if (error?.statusCode !== 422) {
      return;
    }
    if (missingMetricIds.length === 0) {
      showErrorMessage(error.message);

      return;
    }
    deselectMetrics(missingMetricIds);
    showWarningMessage(t(labelMetricsRemoved));
  }, [error?.message]);

  // a failed request draws nothing rather than the chart of the previous request
  const isDrawn = canDraw && !error;

  return {
    data: isDrawn ? data : undefined,
    isLoading: isDrawn && (isLoading || isFetching || !data)
  };
};

export default useChartData;
