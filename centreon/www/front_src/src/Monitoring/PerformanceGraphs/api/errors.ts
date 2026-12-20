import type { ResponseError } from '@centreon/ui';

/**
 * Every HTTP status, and 0 for a request that got none: the errors of the queries given it are all shown in place of
 * what failed, never in the snackbar of useFetchQuery, which has no option to turn it off. A page of graphs would
 * otherwise queue a snackbar per chart and status bar. That includes an expired session (401: the app's keep-alive
 * tells the user once and sends them to the login page) and a 2xx whose body cannot be decoded.
 */
export const errorsShownInPlace = Array.from(
  { length: 600 },
  (_, status) => status
);

/**
 * Whether the API itself answered the error, as JSON with a message. Anything else, such as a network failure or an
 * HTML page from a proxy, comes with a message that is not meant for the user.
 */
export const isApiError = ({
  additionalInformation
}: Pick<ResponseError, 'additionalInformation'>): boolean =>
  typeof additionalInformation === 'object' &&
  additionalInformation !== null &&
  typeof (additionalInformation as { message?: unknown }).message === 'string';

/**
 * The message of an error to show the user: the API's own, or else the generic one given. useFetchQuery logs the raw
 * message to the console.
 */
export const toShownError = (
  error: Pick<ResponseError, 'additionalInformation' | 'message'>,
  genericMessage: string
): string => (isApiError(error) ? error.message : genericMessage);
