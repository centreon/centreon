import {
  Method,
  type ResponseError,
  useMutationQuery,
  useSnackbar
} from '@centreon/ui';

import { range } from 'ramda';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';

import { getImageEndpoint, imagesBaseEndpoint } from '../api/endpoints';
import {
  labelServerUnreachable,
  labelUnexpectedError
} from '../translatedLabels';
import { sendAll, toReasons } from '../utils';

// Every error status, and 0 for a request that got no answer: the outcome of a
// selection is reported once, as a whole, rather than by each of its requests.
const errorStatuses = [0, ...range(400, 600)];

interface Labels {
  // Every request of a selection accepted.
  doneMany: string;
  // The request of a single image accepted.
  doneOne: string;
  // Every request of a selection refused: `{{count}}`, `{{reason}}`.
  noneDone: string;
  // Some requests of a selection refused: `{{failed}}`, `{{count}}`,
  // `{{reason}}`.
  someFailed: string;
}

interface Props {
  labels: Labels;
  method: Method.DELETE | Method.PATCH;
  // Called once the requests are answered, whatever their outcome.
  onSettled: () => void;
}

interface UseBatchRequestsState {
  isMutating: boolean;
  // Resolves with the ids whose request failed.
  run: (ids: Array<number>, payload?: object) => Promise<Array<number>>;
}

// Sends a request for each image and reports the outcome of them all at
// once: done when every request was accepted, partly done with the reasons of
// the failures, or not done. A refused single image reports its reason alone.
export const useBatchRequests = ({
  labels,
  method,
  onSettled
}: Props): UseBatchRequestsState => {
  const { t } = useTranslation();
  const { showErrorMessage, showSuccessMessage, showWarningMessage } =
    useSnackbar();

  // The whole batch: the mutation's own flag follows its latest request only.
  const [isRunning, setIsRunning] = useState(false);

  const { mutateAsync } = useMutationQuery<object, { id: number }>({
    baseEndpoint: imagesBaseEndpoint,
    getEndpoint: getImageEndpoint,
    httpCodesBypassErrorSnackbar: errorStatuses,
    method
  });

  const toFailure = (response: unknown): string | null => {
    const error = response as ResponseError | null;

    // A deletion answered 404 found the image already gone: what was asked.
    if (
      !error?.isError ||
      (method === Method.DELETE && error.statusCode === 404)
    ) {
      return null;
    }

    // The browser's own text for a request without an answer means little
    // to users.
    return error.statusCode === 0
      ? t(labelServerUnreachable)
      : error.message.trim();
  };

  const report = (
    ids: Array<number>,
    responses: Array<unknown>
  ): Array<number> => {
    const failures = responses
      .map((response, index) => ({
        id: ids[index],
        reason: toFailure(response)
      }))
      .filter(
        (failure): failure is { id: number; reason: string } =>
          failure.reason !== null
      );

    if (failures.length === 0) {
      showSuccessMessage(
        t(ids.length === 1 ? labels.doneOne : labels.doneMany)
      );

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

    return failures.map(({ id }) => id);
  };

  const run = async (
    ids: Array<number>,
    payload?: object
  ): Promise<Array<number>> => {
    setIsRunning(true);

    try {
      const responses = await sendAll(ids, (id) =>
        // The requests answer their failures rather than throw: a throw is a
        // bug, logged, and not told as the server's.
        mutateAsync({ _meta: { id }, payload }).catch((error: unknown) => {
          // biome-ignore lint/suspicious/noConsole: a bug, kept for investigation
          console.error(error);

          return {
            isError: true,
            message: t(labelUnexpectedError),
            statusCode: -1
          };
        })
      );
      onSettled();

      return report(ids, responses);
    } finally {
      setIsRunning(false);
    }
  };

  return { isMutating: isRunning, run };
};
