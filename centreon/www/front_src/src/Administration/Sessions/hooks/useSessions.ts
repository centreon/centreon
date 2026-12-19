import { type ListingModel, useFetchQuery } from '@centreon/ui';

import { sessionsListDecoder } from '../api/decoders';
import { sessionsBaseEndpoint, sessionsEndpoint } from '../api/endpoints';
import type { Session } from '../models';

export const sessionsQueryKey = 'administration-sessions';

interface SessionsState {
  // The sessions of the last successful load, kept while another loads or
  // after it fails.
  data?: ListingModel<Session>;
  hasFailed: boolean;
  isFetching: boolean;
  isLoading: boolean;
}

// Every session, in the API's order: by user name, administrators after the
// other users of the same name.
export const useSessions = (): SessionsState => {
  const { data, error, isFetching, isLoading } = useFetchQuery<
    ListingModel<Session>
  >({
    baseEndpoint: sessionsBaseEndpoint,
    decoder: sessionsListDecoder,
    getEndpoint: () => sessionsEndpoint,
    getQueryKey: () => [sessionsQueryKey],
    queryOptions: { suspense: false }
  });

  return { data, hasFailed: !!error, isFetching, isLoading };
};
