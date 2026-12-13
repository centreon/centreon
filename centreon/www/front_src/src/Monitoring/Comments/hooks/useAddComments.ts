import { Method, type ResponseError, useMutationQuery } from '@centreon/ui';

import { commentsEndpoint, monitoringBaseEndpoint } from '../api/endpoints';
import type { AddCommentsPayload } from '../models';
import { useRefreshComments } from './useRefreshComments';

interface UseAddCommentsState {
  addComments: (payload: AddCommentsPayload) => Promise<unknown>;
  isMutating: boolean;
}

export const useAddComments = (): UseAddCommentsState => {
  const refreshComments = useRefreshComments();

  const { isMutating, mutateAsync } = useMutationQuery<
    AddCommentsPayload,
    undefined
  >({
    baseEndpoint: monitoringBaseEndpoint,
    getEndpoint: () => commentsEndpoint,
    method: Method.POST,
    onSuccess: (response) => {
      if (!(response as ResponseError | null)?.isError) {
        refreshComments();
      }
    }
  });

  const addComments = (payload: AddCommentsPayload): Promise<unknown> =>
    mutateAsync({ payload });

  return { addComments, isMutating };
};
