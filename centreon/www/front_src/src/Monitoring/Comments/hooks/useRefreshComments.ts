import { useQueryClient } from '@tanstack/react-query';
import { useCallback } from 'react';

import { commentsQueryKey } from './useComments';

// Adding and deleting are asynchronous: the engine applies the command, then
// the broker stores its effect. The listing is refreshed at once, then again a
// little later, when the change has usually landed.
const delayedRefreshMs = 3_000;

export const useRefreshComments = (): (() => void) => {
  const queryClient = useQueryClient();

  return useCallback(() => {
    const refresh = (): void => {
      queryClient.invalidateQueries({ queryKey: [commentsQueryKey] });
    };

    refresh();
    setTimeout(refresh, delayedRefreshMs);
  }, [queryClient]);
};
