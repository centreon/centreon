import { useFetchQuery } from '@centreon/ui';

import { imageDetailsDecoder } from '../api/decoders';
import { getImageEndpoint, imagesBaseEndpoint } from '../api/endpoints';
import type { ImageDetails } from '../models';

export const imageQueryKey = 'administration-image';

interface ImageState {
  hasFailed: boolean;
  // The last image read, kept after a failed reload.
  image?: ImageDetails;
  isFetching: boolean;
  isLoading: boolean;
  // The latest answer says the image is gone, deleted or synchronized away
  // since it was read.
  isNotFound: boolean;
}

// One image, with what shows it.
export const useImage = (id: number): ImageState => {
  const { data, error, isFetching, isLoading } = useFetchQuery({
    baseEndpoint: imagesBaseEndpoint,
    decoder: imageDetailsDecoder,
    getEndpoint: () => getImageEndpoint({ id }),
    getQueryKey: () => [imageQueryKey, id],
    // Told by the panel.
    httpCodesBypassErrorSnackbar: [404],
    queryOptions: { suspense: false }
  });

  return {
    hasFailed: !!error,
    image: data,
    isFetching,
    isLoading,
    isNotFound: error?.statusCode === 404
  };
};
