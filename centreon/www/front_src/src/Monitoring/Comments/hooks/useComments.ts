import { useAtomValue } from 'jotai';

import {
  type ListingQueryState,
  useListingQuery
} from '../../shared/hooks/useListingQuery';
import { commentsListDecoder } from '../api/decoders';
import { getCommentsEndpoint } from '../api/endpoints';
import {
  filtersAtom,
  limitAtom,
  pageAtom,
  sortFieldAtom,
  sortOrderAtom
} from '../atoms';
import type { Comment } from '../models';

export const commentsQueryKey = 'monitoring-comments';

export const useComments = (): ListingQueryState<Comment> => {
  const filters = useAtomValue(filtersAtom);
  const page = useAtomValue(pageAtom);
  const limit = useAtomValue(limitAtom);
  const sortField = useAtomValue(sortFieldAtom);
  const sortOrder = useAtomValue(sortOrderAtom);

  return useListingQuery<Comment>({
    decoder: commentsListDecoder,
    getEndpoint: () =>
      getCommentsEndpoint({ filters, limit, page, sortField, sortOrder }),
    queryKey: [commentsQueryKey, filters, page, limit, sortField, sortOrder]
  });
};
