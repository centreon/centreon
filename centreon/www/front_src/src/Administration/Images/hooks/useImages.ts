import { type ListingModel, useFetchQuery } from '@centreon/ui';

import { useAtomValue } from 'jotai';

import { imagesListDecoder } from '../api/decoders';
import { getImagesEndpoint, imagesBaseEndpoint } from '../api/endpoints';
import {
  filtersAtom,
  limitAtom,
  pageAtom,
  sortFieldAtom,
  sortOrderAtom
} from '../atoms';
import type { Image } from '../models';

export const imagesQueryKey = 'administration-images';

interface ImagesState {
  // The images of the last successful request, kept while another loads or
  // after a refresh fails. Left out after a failure for other filters, sort
  // or page than those images answer.
  data?: ListingModel<Image>;
  // The latest request failed.
  hasFailed: boolean;
  isFetching: boolean;
  isLoading: boolean;
}

interface Answer {
  // The request the images answer.
  key: string;
  listing: ListingModel<Image>;
}

export const useImages = (): ImagesState => {
  const filters = useAtomValue(filtersAtom);
  const page = useAtomValue(pageAtom);
  const limit = useAtomValue(limitAtom);
  const sortField = useAtomValue(sortFieldAtom);
  const sortOrder = useAtomValue(sortOrderAtom);

  const queryKey = [imagesQueryKey, filters, page, limit, sortField, sortOrder];
  const key = JSON.stringify(queryKey);

  const { data, error, isFetching, isLoading } = useFetchQuery<Answer>({
    baseEndpoint: imagesBaseEndpoint,
    // Each answer carries its request: the hook hands back the last
    // successful one whatever was asked since.
    decoder: imagesListDecoder.map((listing) => ({ key, listing })),
    getEndpoint: () =>
      getImagesEndpoint({ filters, limit, page, sortField, sortOrder }),
    getQueryKey: () => queryKey,
    queryOptions: { suspense: false }
  });

  const hasFailed = !!error;
  const answersAnotherRequest = data?.key !== key;

  return {
    data: hasFailed && answersAnotherRequest ? undefined : data?.listing,
    hasFailed,
    isFetching,
    isLoading
  };
};
