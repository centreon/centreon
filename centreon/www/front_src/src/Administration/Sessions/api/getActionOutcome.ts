import type { ResponseError } from '@centreon/ui';

// - done: the API confirmed the action;
// - refused: the API answered an error, which the mutation already shows;
// - unconfirmed: no answer the API gives, such as an empty error or an HTML
//   page: the action may or may not have been taken.
export type ActionOutcome = 'done' | 'refused' | 'unconfirmed';

export const getActionOutcome = (response: unknown): ActionOutcome => {
  const isError = (response as Partial<ResponseError> | null)?.isError;

  if (isError === false) {
    return 'done';
  }

  return isError === true ? 'refused' : 'unconfirmed';
};
