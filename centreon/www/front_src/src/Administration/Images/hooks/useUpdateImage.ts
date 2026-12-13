import { Method, type ResponseError, useMutationQuery } from '@centreon/ui';

import { getImageEndpoint, imagesBaseEndpoint } from '../api/endpoints';
import type { UpdateImagePayload } from '../models';
import { useRefreshImages } from './useRefreshImages';

interface UpdateImageState {
  isMutating: boolean;
  // Resolves with the error, or null when the image was updated.
  update: (
    id: number,
    payload: UpdateImagePayload
  ) => Promise<ResponseError | null>;
}

// Renames, moves or comments an image. A name already used in the folder is
// answered 409: the form says so on the field rather than in a message.
export const useUpdateImage = (): UpdateImageState => {
  const refresh = useRefreshImages();

  const { isMutating, mutateAsync } = useMutationQuery<
    UpdateImagePayload,
    { id: number }
  >({
    baseEndpoint: imagesBaseEndpoint,
    getEndpoint: getImageEndpoint,
    httpCodesBypassErrorSnackbar: [409],
    method: Method.PATCH
  });

  const update = async (
    id: number,
    payload: UpdateImagePayload
  ): Promise<ResponseError | null> => {
    const response = (await mutateAsync({
      _meta: { id },
      payload
    })) as ResponseError | null;

    if (response?.isError) {
      return response;
    }

    refresh();

    return null;
  };

  return { isMutating, update };
};
