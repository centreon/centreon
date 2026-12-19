import { useQueryClient } from '@tanstack/react-query';
import { useCallback } from 'react';

import { sessionsQueryKey } from './useSessions';

// After an action, the listing must show the sessions it ended as gone.
export const useReloadSessions = (): (() => void) => {
  const queryClient = useQueryClient();

  return useCallback(() => {
    queryClient.invalidateQueries({ queryKey: [sessionsQueryKey] });
  }, [queryClient]);
};
