import { type ListingModel, useFetchQuery } from '@centreon/ui';

import { useAtomValue } from 'jotai';

import { commentsListDecoder } from '../api/decoders';
import { getCommentsEndpoint, monitoringBaseEndpoint } from '../api/endpoints';
import {
  filtersAtom,
  limitAtom,
  pageAtom,
  sortFieldAtom,
  sortOrderAtom
} from '../atoms';
import type { Comment } from '../models';

export const commentsQueryKey = 'monitoring-comments';

// Comments change as the engines apply commands: the listing is polled while
// the page is shown.
const refreshIntervalMs = 15_000;

interface UseCommentsState {
  data?: ListingModel<Comment>;
  // The latest request failed: data, if any, is what an earlier one answered.
  hasFailed: boolean;
  isLoading: boolean;
}

export const useComments = (): UseCommentsState => {
  const filters = useAtomValue(filtersAtom);
  const page = useAtomValue(pageAtom);
  const limit = useAtomValue(limitAtom);
  const sortField = useAtomValue(sortFieldAtom);
  const sortOrder = useAtomValue(sortOrderAtom);

  const { data, error, isLoading } = useFetchQuery<ListingModel<Comment>>({
    baseEndpoint: monitoringBaseEndpoint,
    decoder: commentsListDecoder,
    getEndpoint: () =>
      getCommentsEndpoint({ filters, limit, page, sortField, sortOrder }),
    getQueryKey: () => [
      commentsQueryKey,
      filters,
      page,
      limit,
      sortField,
      sortOrder
    ],
    queryOptions: {
      refetchInterval: refreshIntervalMs,
      suspense: false
    }
  });

  return { data, hasFailed: !!error, isLoading };
};
