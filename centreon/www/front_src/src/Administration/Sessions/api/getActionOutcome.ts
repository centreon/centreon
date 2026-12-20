import type { ResponseError } from '@centreon/ui';

import { range } from 'ramda';

// - done: the API confirmed the action;
// - refused: the API answered a client error, which the mutation already
//   shows;
// - unconfirmed: no response at all (status 0), a server error (500 and
//   above, an HTML error page included: customFetch reads it as an error
//   with its status), or an answer that could not be read: the action may
//   have been committed, and the reload shows the real state.
export type ActionOutcome = 'done' | 'refused' | 'unconfirmed';

const firstServerErrorStatus = 500;

// The statuses an action reports itself as unconfirmed, which the mutation
// must not also show: no response at all, and every server error.
export const unconfirmedStatusCodes = [
  0,
  ...range(firstServerErrorStatus, 600)
];

export const getActionOutcome = (response: unknown): ActionOutcome => {
  const answer = response as Partial<ResponseError> | null;

  if (answer?.isError === false) {
    return 'done';
  }

  if (answer?.isError !== true) {
    return 'unconfirmed';
  }

  const statusCode = answer.statusCode ?? 0;

  return statusCode === 0 || statusCode >= firstServerErrorStatus
    ? 'unconfirmed'
    : 'refused';
};
