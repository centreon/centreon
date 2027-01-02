import { useFetchQuery } from '@centreon/ui';

import { platformStatusBaseEndpoint } from '../../api/endpoints';
import { databasesDecoder } from '../api/decoders';
import { databasesEndpoint } from '../api/endpoints';
import type { Databases } from '../models';

interface DatabasesState {
  data?: Databases;
  hasFailed: boolean;
  isFetching: boolean;
  readAt: number;
  refetch: () => void;
}

// Read once, then when asked: the sizes move slowly, and the database server
// opens every table to tell them.
export const useDatabases = (): DatabasesState => {
  const { data, dataUpdatedAt, error, isFetching, refetch } =
    useFetchQuery<Databases>({
      baseEndpoint: platformStatusBaseEndpoint,
      decoder: databasesDecoder,
      getEndpoint: () => databasesEndpoint,
      getQueryKey: () => ['platform-status-databases'],
      queryOptions: { suspense: false }
    });

  return {
    data,
    hasFailed: !!error,
    isFetching,
    readAt: dataUpdatedAt,
    refetch: () => {
      refetch();
    }
  };
};
