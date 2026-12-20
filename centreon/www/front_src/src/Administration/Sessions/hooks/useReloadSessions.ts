import { useQueryClient } from '@tanstack/react-query';
import { useCallback } from 'react';

import { sessionsQueryKey } from './useSessions';

// Refetches the listing: after an action, so the sessions it ended disappear,
// and on a retry.
export const useReloadSessions = (): (() => void) => {
  const queryClient = useQueryClient();

  return useCallback(() => {
    queryClient.invalidateQueries({ queryKey: [sessionsQueryKey] });
  }, [queryClient]);
};
