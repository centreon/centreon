import type { ResponseError } from '@centreon/ui';

// - done: the API confirmed the action;
// - refused: the API answered an error, which the mutation already shows;
// - unconfirmed: no answer from the API: no response at all (status 0), a
//   gateway or an unavailable server (502 and above), an empty error or an
//   HTML page: the action may or may not have been taken.
export type ActionOutcome = 'done' | 'refused' | 'unconfirmed';

const firstUnconfirmedStatus = 502;

export const getActionOutcome = (response: unknown): ActionOutcome => {
  const answer = response as Partial<ResponseError> | null;

  if (answer?.isError === false) {
    return 'done';
  }

  if (answer?.isError !== true) {
    return 'unconfirmed';
  }

  const statusCode = answer.statusCode ?? 0;

  return statusCode === 0 || statusCode >= firstUnconfirmedStatus
    ? 'unconfirmed'
    : 'refused';
};
