import { useQueryClient } from '@tanstack/react-query';
import { useAtomCallback } from 'jotai/utils';
import { isNil } from 'ramda';
import { useCallback } from 'react';

import { pageAtom } from './atoms';

// Lists again with the current filters, from the first page. Leaving another
// page sends the request by itself.
export const useSearchListing = (): (() => void) => {
  const queryClient = useQueryClient();

  return useAtomCallback(
    useCallback(
      (get, set) => {
        if (isNil(get(pageAtom))) {
          queryClient.invalidateQueries({ queryKey: ['listResources'] });

          return;
        }

        set(pageAtom, undefined);
      },
      [queryClient]
    )
  );
};
