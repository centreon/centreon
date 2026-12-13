import { useQueryClient } from '@tanstack/react-query';
import { useCallback } from 'react';

import { foldersQueryKey } from './useFolders';
import { imageQueryKey } from './useImage';
import { imagesQueryKey } from './useImages';

// After a write, everything it may have changed: the images listed, the
// folders and their counts, and the image shown in the panel.
export const useRefreshImages = (): (() => void) => {
  const queryClient = useQueryClient();

  return useCallback(() => {
    [imagesQueryKey, foldersQueryKey, imageQueryKey].forEach((queryKey) => {
      queryClient.invalidateQueries({ queryKey: [queryKey] });
    });
  }, [queryClient]);
};
