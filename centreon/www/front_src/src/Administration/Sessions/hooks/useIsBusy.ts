import { useIsFetching, useIsMutating } from '@tanstack/react-query';

import { sessionsQueryKey } from './useSessions';

// While the sessions load again or any mutation runs, a row may still show a
// user an action just logged out: acting on it would send that action twice.
export const useIsBusy = (): boolean => {
  const fetchingCount = useIsFetching({ queryKey: [sessionsQueryKey] });
  const mutatingCount = useIsMutating();

  return fetchingCount > 0 || mutatingCount > 0;
};
