import type { ResponseError } from '@centreon/ui';

import { useAddItems } from '../../shared/hooks/useAddItems';
import { commentsEndpoint } from '../api/endpoints';
import type { AddCommentsPayload } from '../models';
import { commentsQueryKey } from './useComments';

interface UseAddCommentsState {
  // Resolves with the error, or null when the request was accepted.
  addComments: (payload: AddCommentsPayload) => Promise<ResponseError | null>;
  isMutating: boolean;
}

export const useAddComments = (): UseAddCommentsState => {
  const { add, isMutating } = useAddItems<AddCommentsPayload>({
    endpoint: commentsEndpoint,
    queryKey: commentsQueryKey
  });

  return { addComments: add, isMutating };
};
