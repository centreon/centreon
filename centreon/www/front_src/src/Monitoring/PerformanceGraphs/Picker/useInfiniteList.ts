import {
  type ListingModel,
  useFetchQuery,
  useIntersectionObserver
} from '@centreon/ui';

import { useEffect, useState } from 'react';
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
 * useFetchQuery keeps returning the data of the previous request until the next one has answered: a page is only
 * stored once its request is done, so that no page of another search or selection ends up in the list.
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

  const { data, isFetching } = useFetchQuery<ListingModel<T>>({
    baseEndpoint: performanceBaseEndpoint,
    decoder,
    getEndpoint: () => getEndpoint(current.page),
    getQueryKey: () => ['performance-graphs', ...queryKey, current.page],
    queryOptions: { enabled }
  });

  useEffect(() => {
    if (!data || isFetching) {
      return;
    }
    setState((previous) => {
      if (previous.key !== key) {
        return previous;
      }
      const pages = [...previous.pages];
      pages[previous.page - 1] = data.result;

      return { ...previous, pages, total: data.meta.total };
    });
  }, [data, isFetching, key]);

  const lastItemRef = useIntersectionObserver({
    action: () =>
      setState((previous) => ({ ...previous, page: previous.page + 1 })),
    loading: isFetching,
    maxPage: Math.ceil(current.total / pickerPageSize),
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
