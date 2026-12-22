import { useFetchQuery } from '@centreon/ui';

import type { JsonDecoder } from 'ts.data.json';

import { availabilityBaseEndpoint } from '../api/endpoints';

interface Props<T extends object> {
  decoder: JsonDecoder.Decoder<T>;
  // nothing is requested without one
  endpoint: string | null;
  // the errors the page tells by itself, without a snackbar
  handledStatusCodes?: Array<number>;
  // queries of the same scope keep the previous answer while the next one loads
  scope?: string;
}

interface AvailabilityQuery<T> {
  data?: T;
  hasFailed: boolean;
  isFetching: boolean;
  refetch: () => void;
  statusCode?: number;
}

// A request to the availability API, that only answers for its own endpoint:
// `useFetchQuery` would go on with the data of the previous one, and show the
// figures of another resource or period as those of the current selection.
export const useAvailabilityQuery = <T extends object>({
  decoder,
  endpoint,
  handledStatusCodes = [],
  scope
}: Props<T>): AvailabilityQuery<T> => {
  const { data, error, isFetching, isPending, refetch } = useFetchQuery<T>({
    baseEndpoint: availabilityBaseEndpoint,
    decoder,
    getEndpoint: () => endpoint ?? '',
    getQueryKey: () => ['availability', scope ?? endpoint, endpoint],
    httpCodesBypassErrorSnackbar: handledStatusCodes,
    queryOptions: {
      enabled: endpoint !== null,
      placeholderData: (previous, previousQuery) =>
        scope !== undefined && previousQuery?.queryKey[1] === scope
          ? previous
          : undefined,
      suspense: false
    }
  });

  return {
    data: isPending || error ? undefined : data,
    hasFailed: !!error && !isFetching,
    isFetching,
    refetch: () => {
      refetch();
    },
    statusCode: error?.statusCode
  };
};
