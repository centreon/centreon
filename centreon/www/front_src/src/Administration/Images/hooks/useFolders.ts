import { type ListingModel, useFetchQuery } from '@centreon/ui';

import { foldersListDecoder } from '../api/decoders';
import {
  foldersPageSize,
  getFoldersEndpoint,
  imagesBaseEndpoint
} from '../api/endpoints';
import type { Folder } from '../models';

export const foldersQueryKey = 'administration-images-folders';

interface FolderPage {
  data?: ListingModel<Folder>;
  hasFailed: boolean;
  isFetching: boolean;
  isLoading: boolean;
}

// One page of folders, asked for once the previous one says there is more.
const useFolderPage = (
  page: number,
  previous: FolderPage | null
): FolderPage => {
  const isNeeded =
    previous === null ||
    (previous.data !== undefined &&
      previous.data.meta.total > (page - 1) * foldersPageSize);

  const { data, error, isFetching, isLoading } = useFetchQuery({
    baseEndpoint: imagesBaseEndpoint,
    decoder: foldersListDecoder,
    // A panel or dialog reading the folders may close while they reload: the
    // page still needs them.
    doNotCancelCallsOnUnmount: true,
    getEndpoint: () => getFoldersEndpoint(page),
    getQueryKey: () => [foldersQueryKey, page],
    // Each component reading the folders would otherwise read every page
    // again as it mounts; the writes refresh them.
    queryOptions: { enabled: isNeeded, staleTime: 30_000, suspense: false }
  });

  return {
    data: isNeeded ? data : undefined,
    hasFailed: isNeeded && !!error,
    isFetching: isNeeded && isFetching,
    isLoading: isNeeded && isLoading
  };
};

interface FoldersState {
  folders: Array<Folder>;
  hasFailed: boolean;
  isFetching: boolean;
  isLoading: boolean;
  // More folders exist than the pages read hold: a folder missing from the
  // list may still exist.
  isTruncated: boolean;
}

// Every folder the user sees, sorted by name: they head the groups of the
// listing, fill the folder pickers and receive the dropped images. Read page
// by page, each page once the previous one has come, 1,000 folders at most:
// a fixed number of queries, as hooks cannot be called in a loop.
export const useFolders = (): FoldersState => {
  const page1 = useFolderPage(1, null);
  const page2 = useFolderPage(2, page1);
  const page3 = useFolderPage(3, page2);
  const page4 = useFolderPage(4, page3);
  const page5 = useFolderPage(5, page4);
  const page6 = useFolderPage(6, page5);
  const page7 = useFolderPage(7, page6);
  const page8 = useFolderPage(8, page7);
  const page9 = useFolderPage(9, page8);
  const page10 = useFolderPage(10, page9);
  const pages = [
    page1,
    page2,
    page3,
    page4,
    page5,
    page6,
    page7,
    page8,
    page9,
    page10
  ];

  return {
    folders: pages.flatMap(({ data }) => data?.result ?? []),
    hasFailed: pages.some(({ hasFailed }) => hasFailed),
    isFetching: pages.some(({ isFetching }) => isFetching),
    isLoading: pages.some(({ isLoading }) => isLoading),
    isTruncated: (page1.data?.meta.total ?? 0) > pages.length * foldersPageSize
  };
};
