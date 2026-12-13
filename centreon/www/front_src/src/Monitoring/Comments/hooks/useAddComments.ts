import { Method, useMutationQuery } from '@centreon/ui';

import { commentsEndpoint, monitoringBaseEndpoint } from '../api/endpoints';
import type { AddCommentsPayload } from '../models';
import { useRefreshComments } from './useRefreshComments';

interface UseAddCommentsState {
  addComments: (payload: AddCommentsPayload) => Promise<unknown>;
}

export const useAddComments = (): UseAddCommentsState => {
  const refreshComments = useRefreshComments();

  // A refused add goes to onError: onSuccess only sees accepted ones.
  const { mutateAsync } = useMutationQuery<AddCommentsPayload, undefined>({
    baseEndpoint: monitoringBaseEndpoint,
    getEndpoint: () => commentsEndpoint,
    method: Method.POST,
    onSuccess: () => refreshComments()
  });

  const addComments = (payload: AddCommentsPayload): Promise<unknown> =>
    mutateAsync({ payload });

  return { addComments };
};
