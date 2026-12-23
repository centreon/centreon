import { type ListingModel, useFetchQuery } from '@centreon/ui';

import { connectedUsersDecoder } from '../api/decoders';
import {
  accessRulesReloadBaseEndpoint,
  connectedUsersEndpoint
} from '../api/endpoints';
import type { ConnectedUser } from '../models';

export const connectedUsersQueryKey = 'access-rules-reload-users';

interface ConnectedUsersState {
  data?: ListingModel<ConnectedUser>;
  hasFailed: boolean;
  isFetching: boolean;
  refetch: () => void;
}

export const useConnectedUsers = (): ConnectedUsersState => {
  const { data, error, isFetching, refetch } = useFetchQuery<
    ListingModel<ConnectedUser>
  >({
    baseEndpoint: accessRulesReloadBaseEndpoint,
    decoder: connectedUsersDecoder,
    getEndpoint: () => connectedUsersEndpoint,
    getQueryKey: () => [connectedUsersQueryKey],
    queryOptions: { suspense: false }
  });

  return { data, hasFailed: !!error, isFetching, refetch };
};
