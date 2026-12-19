import { useQueryClient } from '@tanstack/react-query';
import { useCallback } from 'react';

import { sessionsQueryKey } from './useSessions';

// Loads the sessions again, as the legacy page reloaded after an action.
export const useReloadSessions = (): (() => void) => {
  const queryClient = useQueryClient();

  return useCallback(() => {
    queryClient.invalidateQueries({ queryKey: [sessionsQueryKey] });
  }, [queryClient]);
};
