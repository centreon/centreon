import { useFetchQuery } from '@centreon/ui';

import { userAccessDecoder } from '../api/decoders';
import {
  accessOverviewBaseEndpoint,
  getUserAccessEndpoint
} from '../api/endpoints';
import type { User, UserAccess } from '../models';

interface UserAccessState {
  data?: UserAccess;
  hasFailed: boolean;
  refetch: () => void;
}

export const useUserAccess = (user: User | null): UserAccessState => {
  const { data, error, refetch } = useFetchQuery<UserAccess>({
    baseEndpoint: accessOverviewBaseEndpoint,
    decoder: userAccessDecoder,
    getEndpoint: () => getUserAccessEndpoint(user?.id ?? 0),
    getQueryKey: () => ['access-overview', 'user', user?.id ?? 0],
    queryOptions: { enabled: user !== null, suspense: false }
  });

  return {
    data: user === null ? undefined : data,
    hasFailed: !!error,
    refetch: () => {
      refetch();
    }
  };
};
