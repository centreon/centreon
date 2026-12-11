import { useFetchQuery } from '@centreon/ui';

import { performanceDataDecoder } from '../api/decoders';
import {
  dataEndpoint,
  getDataEndpoint,
  performanceBaseEndpoint,
  type Sampling
} from '../api/endpoints';
import type { PerformanceData } from '../models';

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
  /** Why the series could not be drawn, to show in place of the chart. */
  error?: string;
  isLoading: boolean;
  /** The metrics the API no longer draws for the user: deleted, or no longer granted. */
  missingMetricIds: Array<number>;
}

/** The errors shown in place of the chart rather than in a snackbar. */
const errorsShownInChart = [400, 403, 404, 422, 500, 502, 503, 504];

/** The series of the given metrics over a period, sampled as asked; nothing is asked for without a metric. */
const useChartData = ({
  metricIds,
  start,
  end,
  sampling
}: Props): ChartData => {
  const canDraw = metricIds.length > 0 && Boolean(start) && Boolean(end);

  const { data, error, isLoading, isFetching } = useFetchQuery<PerformanceData>(
    {
      baseEndpoint: performanceBaseEndpoint,
      decoder: performanceDataDecoder,
      getEndpoint: () =>
        getDataEndpoint({
          end: end ?? '',
          metricIds,
          sampling,
          start: start ?? ''
        }),
      getQueryKey: () => [dataEndpoint, metricIds, start, end, sampling],
      httpCodesBypassErrorSnackbar: errorsShownInChart,
      queryOptions: {
        enabled: canDraw,
        placeholderData: (previous) => previous
      }
    }
  );

  const missingMetricIds = getMissingMetricIds(error?.message);

  // A failed request draws nothing rather than the chart of the previous request. Metrics no longer available are
  // deselected, which asks again: that is no error to show.
  const shownError =
    canDraw && error && missingMetricIds.length === 0
      ? error.message
      : undefined;

  return {
    data: canDraw && !error ? data : undefined,
    error: isFetching ? undefined : shownError,
    isLoading: canDraw && (isFetching || (!error && (isLoading || !data))),
    missingMetricIds: canDraw ? missingMetricIds : []
  };
};

export default useChartData;
