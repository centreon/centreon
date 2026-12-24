import { useFetchQuery } from '@centreon/ui';
import { refreshIntervalAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';

import { platformStatusBaseEndpoint } from '../../api/endpoints';
import { pollerPerformanceDecoder } from '../api/decoders';
import { pollerPerformanceEndpoint } from '../api/endpoints';
import type { PollerPerformance } from '../models';

interface PollerPerformanceState {
  data?: PollerPerformance;
  hasFailed: boolean;
  isFetching: boolean;
  refetch: () => void;
}

// Every poller and where its data goes, read again as often as the platform
// refreshes its pages.
export const usePollerPerformance = (): PollerPerformanceState => {
  const refreshInterval = useAtomValue(refreshIntervalAtom);
  const { data, error, isFetching, refetch } = useFetchQuery<PollerPerformance>(
    {
      baseEndpoint: platformStatusBaseEndpoint,
      decoder: pollerPerformanceDecoder,
      getEndpoint: () => pollerPerformanceEndpoint,
      getQueryKey: () => ['poller-performance'],
      queryOptions: {
        refetchInterval: refreshInterval * 1000,
        suspense: false
      }
    }
  );

  return {
    data,
    hasFailed: !!error,
    isFetching,
    refetch: () => {
      refetch();
    }
  };
};
