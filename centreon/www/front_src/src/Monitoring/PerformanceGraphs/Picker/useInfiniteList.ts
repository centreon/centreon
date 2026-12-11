import {
  type ListingModel,
  useFetchQuery,
  useIntersectionObserver
} from '@centreon/ui';

import { useCallback, useEffect, useState } from 'react';
import type { JsonDecoder } from 'ts.data.json';

import { performanceBaseEndpoint } from '../api/endpoints';
import { pickerPageSize } from '../models';

interface Props<T> {
  decoder: JsonDecoder.Decoder<ListingModel<T>>;
  enabled?: boolean;
  /** The endpoint of one page, from 1. */
  getEndpoint: (page: number) => string;
  /** What the list depends on, such as the search and the selection: when it changes, the list starts over. */
  queryKey: Array<unknown>;
}

interface InfiniteList<T> {
  /** Whether the next page is being loaded, the pages before it shown. */
  isFetchingMore: boolean;
  /** Whether the first page is being loaded. */
  isLoading: boolean;
  items: Array<T>;
  /** To put on the last item drawn: once it is in view, the next page is loaded. */
  lastItemRef: (node: Element | null) => void;
  total: number;
}

interface Pages<T> {
  key: string;
  page: number;
  pages: Array<Array<T>>;
  total: number;
}

/**
 * A list of the API loaded a page of pickerPageSize items at a time, the next one once its last item scrolls into
 * view. useInfiniteScrollListing of @centreon/ui is not used: it builds the parameters of the legacy API (limit,
 * search), where this API takes itemsPerPage and filters.
 *
 * useFetchQuery keeps returning the last data it received, whatever the request, while the next one is pending, has
 * failed or is disabled: a page is only stored once its own request has succeeded, so that no page of another search
 * or selection, nor a page twice, ends up in the list. A page that failed is requested again, rather than skipped,
 * the next time the end of the list scrolls into view.
 */
const useInfiniteList = <T>({
  queryKey,
  getEndpoint,
  decoder,
  enabled = true
}: Props<T>): InfiniteList<T> => {
  const key = JSON.stringify(queryKey);
  const [state, setState] = useState<Pages<T>>({
    key,
    page: 1,
    pages: [],
    total: 0
  });

  // another search or selection: the list starts over, before this render uses the pages of the previous one
  const current =
    state.key === key ? state : { key, page: 1, pages: [], total: 0 };
  if (current !== state) {
    setState(current);
  }

  const { data, error, isFetching, isSuccess, refetch } = useFetchQuery<
    ListingModel<T>
  >({
    baseEndpoint: performanceBaseEndpoint,
    decoder,
    getEndpoint: () => getEndpoint(current.page),
    getQueryKey: () => ['performance-graphs', ...queryKey, current.page],
    queryOptions: { enabled }
  });

  // the request of this key and page has answered, and not with an error: data is its answer
  const answer = enabled && isSuccess && !error ? data : undefined;

  useEffect(() => {
    if (!answer) {
      return;
    }
    setState((previous) => {
      if (previous.key !== key) {
        return previous;
      }
      const pages = [...previous.pages];
      pages[previous.page - 1] = answer.result;

      return { ...previous, pages, total: answer.meta.total };
    });
  }, [answer, key]);

  const isPageMissing = current.pages.length < current.page;

  const loadMore = useCallback((): void => {
    if (isPageMissing) {
      refetch();

      return;
    }
    setState((previous) => ({ ...previous, page: previous.page + 1 }));
  }, [isPageMissing, refetch]);

  const lastItemRef = useIntersectionObserver({
    action: loadMore,
    loading: isFetching,
    // while the current page is missing, the observer must be let to ask for it again
    maxPage: isPageMissing
      ? current.page + 1
      : Math.ceil(current.total / pickerPageSize),
    page: current.page
  });

  const items = enabled ? current.pages.flat() : [];

  return {
    isFetchingMore: enabled && isFetching && current.page > 1,
    isLoading: enabled && isFetching && current.pages.length === 0,
    items,
    lastItemRef,
    total: enabled ? current.total : 0
  };
};

export default useInfiniteList;
