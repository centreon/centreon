import { useFetchQuery } from '@centreon/ui';

import { imageDetailsDecoder } from '../api/decoders';
import { getImageEndpoint, imagesBaseEndpoint } from '../api/endpoints';
import type { ImageDetails } from '../models';

export const imageQueryKey = 'administration-image';

interface ImageState {
  hasFailed: boolean;
  image?: ImageDetails;
  isFetching: boolean;
  isLoading: boolean;
}

// One image, with what shows it.
export const useImage = (id: number): ImageState => {
  const { data, error, isFetching, isLoading } = useFetchQuery({
    baseEndpoint: imagesBaseEndpoint,
    decoder: imageDetailsDecoder,
    getEndpoint: () => getImageEndpoint({ id }),
    getQueryKey: () => [imageQueryKey, id],
    queryOptions: { suspense: false }
  });

  return { hasFailed: !!error, image: data, isFetching, isLoading };
};
