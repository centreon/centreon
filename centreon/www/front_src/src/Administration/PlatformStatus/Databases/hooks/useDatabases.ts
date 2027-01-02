import { useFetchQuery } from '@centreon/ui';

import { platformStatusBaseEndpoint } from '../../api/endpoints';
import { databasesDecoder } from '../api/decoders';
import { databasesEndpoint } from '../api/endpoints';
import type { Databases } from '../models';

interface ReadDatabases extends Databases {
  // a refresh that fails leaves it as it is, as it does for the figures
  readAt: number;
}

interface DatabasesState {
  data?: ReadDatabases;
  hasFailed: boolean;
  isFetching: boolean;
  refetch: () => void;
}

const decoder = databasesDecoder.map(
  (databases): ReadDatabases => ({ ...databases, readAt: Date.now() })
);

// Read once, then when asked: the sizes move slowly, and the database server
// opens every table to tell them.
export const useDatabases = (): DatabasesState => {
  const { data, error, isFetching, refetch } = useFetchQuery<ReadDatabases>({
    baseEndpoint: platformStatusBaseEndpoint,
    decoder,
    getEndpoint: () => databasesEndpoint,
    getQueryKey: () => ['platform-status-databases'],
    queryOptions: { suspense: false }
  });

  return {
    data,
    hasFailed: !!error,
    isFetching,
    refetch: () => {
      refetch();
    }
  };
};
