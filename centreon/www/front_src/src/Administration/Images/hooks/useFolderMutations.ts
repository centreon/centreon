import { Method, type ResponseError, useMutationQuery } from '@centreon/ui';

import {
  foldersEndpoint,
  getFolderEndpoint,
  imagesBaseEndpoint
} from '../api/endpoints';
import type { FolderPayload } from '../models';
import { useRefreshImages } from './useRefreshImages';

// Resolves with the error, or with what the API answered.
type Outcome = { error: ResponseError } | { error: null; response: unknown };

interface FolderMutationsState {
  createFolder: (payload: FolderPayload) => Promise<Outcome>;
  deleteFolder: (id: number) => Promise<Outcome>;
  isMutating: boolean;
  updateFolder: (id: number, payload: FolderPayload) => Promise<Outcome>;
}

const toOutcome = (response: unknown): Outcome =>
  (response as ResponseError | null)?.isError
    ? { error: response as ResponseError }
    : { error: null, response };

// What the folder forms tell themselves: a conflict, and a refused name, as a
// directory of that name already on the disk (422).
const formCodes = [409, 422];

// The folders are kept by administrators and the users granted every folder.
// The forms tell a refused name on the field: see `useFolderFormErrors`.
export const useFolderMutations = (): FolderMutationsState => {
  const refresh = useRefreshImages();

  const create = useMutationQuery<FolderPayload, undefined>({
    baseEndpoint: imagesBaseEndpoint,
    getEndpoint: () => foldersEndpoint,
    httpCodesBypassErrorSnackbar: formCodes,
    method: Method.POST
  });
  const update = useMutationQuery<FolderPayload, { id: number }>({
    baseEndpoint: imagesBaseEndpoint,
    getEndpoint: getFolderEndpoint,
    httpCodesBypassErrorSnackbar: formCodes,
    method: Method.PATCH
  });
  const remove = useMutationQuery<object, { id: number }>({
    baseEndpoint: imagesBaseEndpoint,
    getEndpoint: getFolderEndpoint,
    // Told in the dialog, which stays open.
    httpCodesBypassErrorSnackbar: [409],
    method: Method.DELETE
  });

  const settle = (response: unknown): Outcome => {
    const outcome = toOutcome(response);

    if (outcome.error === null) {
      refresh();
    }

    return outcome;
  };

  return {
    createFolder: async (payload) =>
      settle(await create.mutateAsync({ payload })),
    deleteFolder: async (id) =>
      settle(await remove.mutateAsync({ _meta: { id } })),
    isMutating: create.isMutating || update.isMutating || remove.isMutating,
    updateFolder: async (id, payload) =>
      settle(await update.mutateAsync({ _meta: { id }, payload }))
  };
};
