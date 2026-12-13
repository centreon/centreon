import {
  Method,
  type ResponseError,
  useMutationQuery,
  useSnackbar
} from '@centreon/ui';

import { range } from 'ramda';
import { useTranslation } from 'react-i18next';

import { getCommentEndpoint, monitoringBaseEndpoint } from '../api/endpoints';
import {
  labelDeletionRequested,
  labelNoDeletionDone,
  labelSomeDeletionsFailed
} from '../translatedLabels';
import { useRefreshComments } from './useRefreshComments';

// Every error status, and 0 for a request that got no answer: the outcome of a
// selection is reported once, as a whole, rather than by each of its requests.
const errorStatuses = [0, ...range(400, 600)];

// A comment not found is already gone, deleted elsewhere or by the engine:
// what was asked is done.
const isAlreadyGone = (response: ResponseError): boolean =>
  response.statusCode === 404;

interface UseDeleteCommentsState {
  // Resolves with the ids whose deletion failed.
  deleteComments: (ids: Array<number>) => Promise<Array<number>>;
  isMutating: boolean;
}

export const useDeleteComments = (): UseDeleteCommentsState => {
  const { t } = useTranslation();
  const { showErrorMessage, showSuccessMessage, showWarningMessage } =
    useSnackbar();
  const refreshComments = useRefreshComments();

  const { isMutating, mutateAsync } = useMutationQuery<object, { id: number }>({
    baseEndpoint: monitoringBaseEndpoint,
    getEndpoint: getCommentEndpoint,
    httpCodesBypassErrorSnackbar: errorStatuses,
    method: Method.DELETE
  });

  // Each delete names one comment: a selection becomes one request per comment,
  // sent together. The listing is refreshed once, whatever happened, as even a
  // partial failure changed comments.
  const deleteComments = async (ids: Array<number>): Promise<Array<number>> => {
    const responses = await Promise.all(
      ids.map((id) => mutateAsync({ _meta: { id } }))
    );

    refreshComments();

    const failures = responses
      .map((response, index) => ({
        id: ids[index],
        message:
          (response as ResponseError | null)?.isError &&
          !isAlreadyGone(response as ResponseError)
            ? (response as ResponseError).message
            : null
      }))
      .filter(({ message }) => message !== null);

    if (failures.length === 0) {
      showSuccessMessage(t(labelDeletionRequested));

      return [];
    }

    const reason = failures[0].message as string;

    if (failures.length === ids.length) {
      showErrorMessage(
        ids.length === 1
          ? reason
          : t(labelNoDeletionDone, { count: ids.length, reason })
      );
    } else {
      showWarningMessage(
        t(labelSomeDeletionsFailed, {
          count: ids.length,
          failed: failures.length,
          reason
        })
      );
    }

    return failures.map(({ id }) => id);
  };

  return { deleteComments, isMutating };
};
