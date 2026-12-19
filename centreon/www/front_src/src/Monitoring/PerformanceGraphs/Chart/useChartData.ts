import { useFetchQuery } from '@centreon/ui';

import { performanceDataDecoder } from '../api/decoders';
import {
  dataEndpoint,
  getDataEndpoint,
  performanceBaseEndpoint,
  type Sampling
} from '../api/endpoints';
import type { PerformanceData } from '../models';

/**
 * The ids of the 422 "Metrics not found: 12, 13." the API returns when some requested metrics were deleted or are no
 * longer granted; empty for any other error.
 */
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

/**
 * The errors shown in place of what failed rather than in the default snackbar: a page of graphs would otherwise
 * queue a snackbar per chart and status bar. That includes a network failure (0), an expired session (401, which the
 * keep-alive of the app reports once) and a timeout or rate limit (408, 429). On the series, 422 is also how missing
 * metrics come back, which the caller reports itself.
 */
export const errorsShownInPlace = [
  0, 400, 401, 403, 404, 408, 422, 429, 500, 502, 503, 504
];

/**
 * The series of the given metrics over a period, sampled as asked; nothing is requested without a metric or a period.
 * While a new request runs, the previous data stays drawn (placeholderData) so that the chart does not flash empty.
 */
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
      httpCodesBypassErrorSnackbar: errorsShownInPlace,
      queryOptions: {
        enabled: canDraw,
        placeholderData: (previous) => previous
      }
    }
  );

  const missingMetricIds = getMissingMetricIds(error?.message);

  // A failed request draws nothing rather than the chart of the previous request. Missing metrics are not an error
  // to show: the caller deselects them, which sends a new request for the others.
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
