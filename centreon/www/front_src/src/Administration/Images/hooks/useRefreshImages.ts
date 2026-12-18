import { foldersQueryKey } from './useFolders';
import { imageQueryKey } from './useImage';
import { imagesQueryKey } from './useImages';
import { useReloadQueries } from './useReloadQueries';

const refreshedQueryKeys = [imagesQueryKey, foldersQueryKey, imageQueryKey];

// After a write, everything it may have changed: the images listed, the
// folders and their counts, and the image shown in the panel.
export const useRefreshImages = (): (() => void) =>
  useReloadQueries(refreshedQueryKeys);
