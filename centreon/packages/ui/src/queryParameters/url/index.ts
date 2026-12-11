import { equals, fromPairs, startsWith } from 'ramda';

import type { QueryParameter } from '../models';

const setUrlQueryParameters = (
  queryParameters: Array<QueryParameter>
): void => {
  const urlQueryParameters = new URLSearchParams(window.location.search);

  queryParameters.forEach(({ name, value }) => {
    urlQueryParameters.set(name, JSON.stringify(value));
  });

  window.history.pushState(
    {},
    '',
    `${window.location.pathname}?${urlQueryParameters.toString()}`
  );
};

/**
 * A value as it was set by setUrlQueryParameters, JSON encoded; any other value, such as an ISO date or a host name
 * another page put in the URL, is kept as it is rather than failing the page reading it.
 */
const parseValue = (value: string): unknown => {
  try {
    return JSON.parse(value);
  } catch {
    return value;
  }
};

const getUrlQueryParameters = <
  TQueryParameters extends Record<string, unknown>
>(): TQueryParameters => {
  const urlParams = new URLSearchParams(window.location.search);

  const entries = [...urlParams.entries()].map<[string, unknown]>(
    ([key, value]) => {
      if (
        startsWith('/', value) ||
        (!equals('false', value) &&
          !equals('true', value) &&
          !equals(value.match(/^[a-zA-Z]/), null))
      ) {
        return [key, value];
      }

      return [key, parseValue(value)];
    }
  );

  return fromPairs(entries) as TQueryParameters;
};

export { getUrlQueryParameters, setUrlQueryParameters };
