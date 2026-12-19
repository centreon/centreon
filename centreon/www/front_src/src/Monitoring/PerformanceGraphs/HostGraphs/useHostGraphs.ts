import { type ListingModel, useFetchQuery } from '@centreon/ui';

import { useEffect, useMemo, useState } from 'react';

import { metricsDecoder } from '../api/decoders';
import {
  getHostMetricsEndpoint,
  maxItemsPerPage,
  performanceBaseEndpoint
} from '../api/endpoints';
import type { HostReference } from '../deepLink';
import type { PerformanceMetric } from '../models';
import { type HostGraph, maxHostGraphMetrics, toHostGraphs } from './models';

/** Shown in place of the graphs, with a retry, rather than in a snackbar. */
const errorsShownInPlace = [400, 403, 404, 422, 500, 502, 503, 504];

interface Pages {
  /** The host the pages belong to, so that another host starts over. */
  key: string;
  pages: Array<Array<PerformanceMetric>>;
  total: number;
}

interface HostGraphs {
  /** Why the graphs could not be listed. */
  error?: string;
  graphs: Array<HostGraph>;
  /** Until every page is listed: the graphs are drawn once their list is complete. */
  isLoading: boolean;
  /** Asks again for the page that failed. */
  retry: () => void;
  /** How many metrics the host has, past maxHostGraphMetrics included. */
  total: number;
}

/**
 * One graph per service of the host, from every page of its metrics, asked for one after the other: the API pages
 * hold at most maxItemsPerPage metrics, and the pages are light next to the series the graphs then draw. The API
 * lists only what the user may see, leaving hidden metrics out: a service none of whose metrics the user may see has
 * no graph, and a host they may not see answers as an unknown one, with no graph.
 *
 * useFetchQuery keeps returning the last data it received while the next page is pending: a page is only stored once
 * its own request has succeeded, as useInfiniteList does.
 */
const useHostGraphs = (host: HostReference | null): HostGraphs => {
  const key = JSON.stringify(host);
  const [state, setState] = useState<Pages>({ key, pages: [], total: 0 });

  const current = state.key === key ? state : { key, pages: [], total: 0 };
  if (current !== state) {
    setState(current);
  }

  const page = current.pages.length + 1;
  const isComplete =
    current.pages.length > 0 &&
    current.pages.length * maxItemsPerPage >=
      Math.min(current.total, maxHostGraphMetrics);
  const isEnabled = host !== null && !isComplete;

  const { data, error, isFetching, isSuccess, refetch } = useFetchQuery<
    ListingModel<PerformanceMetric>
  >({
    baseEndpoint: performanceBaseEndpoint,
    decoder: metricsDecoder,
    getEndpoint: () => (host ? getHostMetricsEndpoint({ host, page }) : ''),
    getQueryKey: () => ['performance-graphs', 'host-graphs', key, page],
    httpCodesBypassErrorSnackbar: errorsShownInPlace,
    queryOptions: { enabled: isEnabled, suspense: false }
  });

  // the request of this host and page has answered, and not with an error: data is its answer
  const answer = isEnabled && isSuccess && !error ? data : undefined;

  useEffect(() => {
    if (!answer) {
      return;
    }
    setState((previous) =>
      previous.key !== key || previous.pages.length !== page - 1
        ? previous
        : {
            key,
            pages: [...previous.pages, answer.result],
            total: answer.meta.total
          }
    );
  }, [answer, key, page]);

  const graphs = useMemo(
    () =>
      isComplete
        ? toHostGraphs(current.pages.flat().slice(0, maxHostGraphMetrics))
        : [],
    [isComplete, current.pages]
  );

  return {
    // a retry spins rather than showing the error it is retrying
    error: isEnabled && error && !isFetching ? error.message : undefined,
    graphs,
    isLoading: isEnabled && (isFetching || !error),
    retry: (): void => {
      refetch();
    },
    total: current.total
  };
};

export default useHostGraphs;
