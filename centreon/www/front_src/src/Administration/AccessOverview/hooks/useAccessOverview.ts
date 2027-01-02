import { useFetchQuery } from '@centreon/ui';

import { accessOverviewDecoder } from '../api/decoders';
import {
  accessOverviewBaseEndpoint,
  accessOverviewEndpoint
} from '../api/endpoints';
import type { AccessOverview } from '../models';

export interface ReadAccessOverview extends AccessOverview {
  readAt: number;
}

interface AccessOverviewState {
  data?: ReadAccessOverview;
  hasFailed: boolean;
  isFetching: boolean;
  refetch: () => void;
}

const decoder = accessOverviewDecoder.map(
  (overview): ReadAccessOverview => ({ ...overview, readAt: Date.now() })
);

export const useAccessOverview = (isEnabled: boolean): AccessOverviewState => {
  const { data, error, isFetching, refetch } =
    useFetchQuery<ReadAccessOverview>({
      baseEndpoint: accessOverviewBaseEndpoint,
      decoder,
      getEndpoint: () => accessOverviewEndpoint,
      getQueryKey: () => ['access-overview'],
      queryOptions: { enabled: isEnabled, suspense: false }
    });

  return {
    data,
    hasFailed: !!error,
    isFetching,
    refetch: () => {
      refetch();
    }
  };
};
