import { type ListingModel, useFetchQuery } from '@centreon/ui';

import { useEffect, useMemo, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { metricsDecoder } from '../api/decoders';
import {
  getHostMetricsEndpoint,
  performanceBaseEndpoint
} from '../api/endpoints';
import { errorsShownInPlace, toShownError } from '../api/errors';
import type { HostReference } from '../deepLink';
import type { PerformanceMetric } from '../models';
import { labelUnreadableAnswer } from '../translatedLabels';
import { type HostGraph, maxHostGraphMetrics, toHostGraphs } from './models';

interface Pages {
  /** The host the pages belong to, so that another host starts over. */
  key: string;
  pages: Array<Array<PerformanceMetric>>;
  total: number;
}

interface HostGraphs {
  error?: string;
  graphs: Array<HostGraph>;
  /** Until every page is listed, unless a request failed: the graphs are drawn once their list is complete. */
  isLoading: boolean;
  retry: () => void;
  /** How many metrics the host has, past maxHostGraphMetrics included. */
  total: number;
}

/**
 * One graph per service of the host, from its metrics listed page by page until the total (at most
 * maxHostGraphMetrics) is received or a page comes back empty. Metrics are counted rather than pages since the server
 * may put fewer than maxItemsPerPage in a page. A page is stored once its own request succeeds: useFetchQuery keeps
 * the previous data meanwhile, which is never stored as another page. A service the cut at maxHostGraphMetrics may
 * split has its graph flagged (see toHostGraphs).
 */
const useHostGraphs = (host: HostReference | null): HostGraphs => {
  const { t } = useTranslation();
  const key = JSON.stringify(host);
  const [state, setState] = useState<Pages>({ key, pages: [], total: 0 });

  // the last answer stored, and the page it was stored as
  const storedRef = useRef<{
    answer: ListingModel<PerformanceMetric>;
    key: string;
    page: number;
  } | null>(null);

  const current = state.key === key ? state : { key, pages: [], total: 0 };
  if (current !== state) {
    setState(current);
  }

  const page = current.pages.length + 1;
  const received = current.pages.reduce(
    (count, metrics) => count + metrics.length,
    0
  );
  const isComplete =
    current.pages.length > 0 &&
    (current.pages[current.pages.length - 1].length === 0 ||
      received >= Math.min(current.total, maxHostGraphMetrics));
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

  // the request of this host and page has answered without an error: data is its answer, or the one before (see below)
  const answer = isEnabled && isSuccess && !error ? data : undefined;

  useEffect(() => {
    // useFetchQuery gives back the last data it decoded until it decodes more, whatever the page or host: after a 204,
    // that is the page stored last, which is not stored as another one. The same page asked for again, as on coming
    // back to a host, is stored again.
    const stored = storedRef.current;
    if (
      !answer ||
      (answer === stored?.answer &&
        (stored.key !== key || stored.page !== page))
    ) {
      return;
    }
    storedRef.current = { answer, key, page };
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
        ? toHostGraphs({ metrics: current.pages.flat(), total: current.total })
        : [],
    [isComplete, current.pages, current.total]
  );

  return {
    // a retry spins rather than showing the error it is retrying
    error:
      isEnabled && error && !isFetching
        ? toShownError(error, t(labelUnreadableAnswer))
        : undefined,
    graphs,
    isLoading: isEnabled && (isFetching || !error),
    retry: (): void => {
      refetch();
    },
    total: current.total
  };
};

export default useHostGraphs;
