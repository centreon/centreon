import { useQueryClient } from '@tanstack/react-query';
import { useCallback } from 'react';

// Writes are asynchronous: the engine applies the command, then the broker
// stores its effect. The listing is refreshed at once, then again a little
// later, when the change has usually landed.
const delayedRefreshMs = 3_000;

export const useRefreshListing = (queryKey: string): (() => void) => {
  const queryClient = useQueryClient();

  return useCallback(() => {
    const refresh = (): void => {
      queryClient.invalidateQueries({ queryKey: [queryKey] });
    };

    refresh();
    setTimeout(refresh, delayedRefreshMs);
  }, [queryClient, queryKey]);
};
