import { useQueryClient } from '@tanstack/react-query';
import { useCallback } from 'react';

// Loads again the queries of these keys: those shown refetch at once, the
// others when next shown.
export const useReloadQueries = (queryKeys: Array<string>): (() => void) => {
  const queryClient = useQueryClient();

  return useCallback(() => {
    queryKeys.forEach((queryKey) => {
      queryClient.invalidateQueries({ queryKey: [queryKey] });
    });
  }, [queryClient, queryKeys]);
};
