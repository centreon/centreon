import { useFetchQuery } from '@centreon/ui';

import { platformStatusBaseEndpoint } from '../../api/endpoints';
import { engineStatisticsDecoder } from '../api/decoders';
import { getEngineStatisticsEndpoint } from '../api/endpoints';
import type { EngineStatistics, Period } from '../models';

interface EngineStatisticsState {
  data?: EngineStatistics;
  hasFailed: boolean;
  isFetching: boolean;
  isNotFound: boolean;
  refetch: () => void;
}

// The statistics of the engine of a poller over the period.
export const useEngineStatistics = ({
  period,
  pollerId
}: {
  period: Period | null;
  pollerId: number | null;
}): EngineStatisticsState => {
  const isReady = pollerId !== null && period !== null;
  const { data, error, isFetching, refetch } = useFetchQuery<EngineStatistics>({
    baseEndpoint: platformStatusBaseEndpoint,
    decoder: engineStatisticsDecoder,
    getEndpoint: () =>
      isReady
        ? getEngineStatisticsEndpoint({
            end: period.end,
            pollerId,
            start: period.start
          })
        : '',
    getQueryKey: () => [
      'engine-statistics',
      pollerId,
      period?.start,
      period?.end
    ],
    // the page tells by itself that a poller is not found
    httpCodesBypassErrorSnackbar: [404],
    queryOptions: { enabled: isReady, suspense: false }
  });

  return {
    // `useFetchQuery` goes on with the previous data until the next loads: fine
    // from one period to the next, not from one poller to another
    data: !error && data?.pollerId === pollerId ? data : undefined,
    hasFailed: !!error,
    isFetching,
    isNotFound: error?.statusCode === 404,
    refetch: () => {
      refetch();
    }
  };
};
