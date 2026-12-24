import { useFetchQuery } from '@centreon/ui';
import { refreshIntervalAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';

import { platformStatusBaseEndpoint } from '../../api/endpoints';
import { brokerStatisticsDecoder } from '../api/decoders';
import { getBrokerStatisticsEndpoint } from '../api/endpoints';
import type { BrokerStatistics } from '../models';

interface BrokerStatisticsState {
  data?: BrokerStatistics;
  hasFailed: boolean;
  isFetching: boolean;
  isNotFound: boolean;
  refetch: () => void;
}

// The statistics of the brokers of a poller, read again as often as the
// platform refreshes its pages.
export const useBrokerStatistics = (
  pollerId: number | null
): BrokerStatisticsState => {
  const refreshInterval = useAtomValue(refreshIntervalAtom);
  const { data, error, isFetching, refetch } = useFetchQuery<BrokerStatistics>({
    baseEndpoint: platformStatusBaseEndpoint,
    decoder: brokerStatisticsDecoder,
    getEndpoint: () => getBrokerStatisticsEndpoint(pollerId ?? 0),
    getQueryKey: () => ['broker-statistics', pollerId],
    // the page tells by itself that a poller is not found
    httpCodesBypassErrorSnackbar: [404],
    queryOptions: {
      enabled: pollerId !== null,
      refetchInterval: refreshInterval * 1000,
      suspense: false
    }
  });

  return {
    // `useFetchQuery` goes on with the last ones it received: those of the
    // previous poller until the next loads, those of this one when a refresh fails
    data: data?.pollerId === pollerId ? data : undefined,
    hasFailed: !!error,
    isFetching,
    isNotFound: error?.statusCode === 404,
    refetch: () => {
      refetch();
    }
  };
};
