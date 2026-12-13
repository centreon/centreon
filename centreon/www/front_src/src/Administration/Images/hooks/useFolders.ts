import { useFetchQuery } from '@centreon/ui';

import { foldersListDecoder } from '../api/decoders';
import { getFoldersEndpoint, imagesBaseEndpoint } from '../api/endpoints';
import type { Folder } from '../models';

export const foldersQueryKey = 'administration-images-folders';

interface FoldersState {
  folders: Array<Folder>;
  hasFailed: boolean;
  isLoading: boolean;
}

// The folders the user sees, sorted by name: they head the groups of the
// listing, fill the folder pickers and receive the dropped images.
export const useFolders = (): FoldersState => {
  const { data, error, isLoading } = useFetchQuery({
    baseEndpoint: imagesBaseEndpoint,
    decoder: foldersListDecoder,
    getEndpoint: getFoldersEndpoint,
    getQueryKey: () => [foldersQueryKey],
    queryOptions: { suspense: false }
  });

  return {
    folders: data?.result ?? [],
    hasFailed: !!error,
    isLoading
  };
};
