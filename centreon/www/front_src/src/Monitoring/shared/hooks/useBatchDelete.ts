import {
  Method,
  type ResponseError,
  useMutationQuery,
  useSnackbar
} from '@centreon/ui';

import { range } from 'ramda';
import { useTranslation } from 'react-i18next';

import { monitoringBaseEndpoint } from '../api/endpoints';
import { labelServerUnreachable } from '../translatedLabels';
import { toReasons } from '../utils';

// Every error status, and 0 for a request that got no answer: the outcome of a
// selection is reported once, as a whole, rather than by each of its requests.
const errorStatuses = [0, ...range(400, 600)];

// Worth trying again: no answer, or the server failing. A refusal (403, 404,
// 409) would be refused again.
const isRetryable = (statusCode: number): boolean =>
  statusCode === 0 || statusCode >= 500;

interface Labels {
  // Every request accepted.
  done: string;
  // Every request of a selection refused: `{{count}}`, `{{reason}}`.
  noneDone: string;
  // Some requests of a selection refused: `{{failed}}`, `{{count}}`,
  // `{{reason}}`.
  someFailed: string;
}

interface Props {
  getEndpoint: (parameters: { id: number }) => string;
  labels: Labels;
  // What a 404 means. Left out, the item is already gone, which is what was
  // asked. Given, the request failed for that reason: the item may still be
  // there, out of the user's sight.
  notFoundReason?: string;
  // Called once the requests are answered, whatever their outcome.
  onSettled: () => void;
}

interface UseBatchDeleteState {
  // Resolves with the ids whose request failed but may succeed if sent again.
  deleteItems: (ids: Array<number>) => Promise<Array<number>>;
}

// Sends a DELETE for each item, together, and reports the outcome of them all
// at once: done when every request was accepted, else partly done or not done,
// with the distinct reasons of the failures, up to three of them and an
// ellipsis for more. A refused single item reports its reason alone.
export const useBatchDelete = ({
  getEndpoint,
  labels,
  notFoundReason,
  onSettled
}: Props): UseBatchDeleteState => {
  const { t } = useTranslation();
  const { showErrorMessage, showSuccessMessage, showWarningMessage } =
    useSnackbar();

  const { mutateAsync } = useMutationQuery<object, { id: number }>({
    baseEndpoint: monitoringBaseEndpoint,
    getEndpoint,
    httpCodesBypassErrorSnackbar: errorStatuses,
    method: Method.DELETE
  });

  const toFailure = (
    response: unknown,
    id: number
  ): { id: number; reason: string; statusCode: number } | null => {
    const error = response as ResponseError | null;

    if (!error?.isError) {
      return null;
    }

    if (error.statusCode === 404) {
      return notFoundReason
        ? { id, reason: t(notFoundReason), statusCode: 404 }
        : null;
    }

    // The browser's own text for a request without an answer means little
    // to users.
    const reason =
      error.statusCode === 0 ? t(labelServerUnreachable) : error.message;

    return { id, reason, statusCode: error.statusCode };
  };

  const deleteItems = async (ids: Array<number>): Promise<Array<number>> => {
    const responses = await Promise.all(
      ids.map((id) => mutateAsync({ _meta: { id } }))
    );

    onSettled();

    const failures = responses
      .map((response, index) => toFailure(response, ids[index]))
      .filter((failure) => failure !== null);

    if (failures.length === 0) {
      showSuccessMessage(t(labels.done));

      return [];
    }

    const reason = toReasons(failures.map((failure) => failure.reason));
    // The reasons are the API's text: React escapes it already, escaping it
    // here too would show its quotes as `&quot;`.
    const interpolation = { escapeValue: false };

    if (failures.length === ids.length) {
      showErrorMessage(
        ids.length === 1
          ? reason
          : t(labels.noneDone, { count: ids.length, interpolation, reason })
      );
    } else {
      showWarningMessage(
        t(labels.someFailed, {
          count: ids.length,
          failed: failures.length,
          interpolation,
          reason
        })
      );
    }

    return failures
      .filter(({ statusCode }) => isRetryable(statusCode))
      .map(({ id }) => id);
  };

  return { deleteItems };
};
