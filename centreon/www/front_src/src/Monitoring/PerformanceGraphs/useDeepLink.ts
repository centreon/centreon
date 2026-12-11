import { type ListingModel, useFetchQuery, useSnackbar } from '@centreon/ui';

import { useSetAtom } from 'jotai';
import { useEffect, useMemo, useRef } from 'react';
import { useTranslation } from 'react-i18next';

import { metricsDecoder } from './api/decoders';
import {
  getMetricsPageEndpoint,
  maxItemsPerPage,
  performanceBaseEndpoint
} from './api/endpoints';
import {
  clearSelectionDerivedAtom,
  replaceSelectionDerivedAtom
} from './atoms';
import { type DeepLink, type ResourceName, toResourceFilter } from './deepLink';
import {
  maxSelectedMetrics,
  metaServicesHostName,
  type PerformanceMetric
} from './models';
import {
  labelLinkNothingFound,
  labelLinkPartlyFound,
  labelLinkTooManyMetrics
} from './translatedLabels';

/** Names as the database compares them: regardless of case, accents and trailing spaces. */
const isSameName = (first: string, second: string): boolean =>
  first.trimEnd().localeCompare(second.trimEnd(), undefined, {
    sensitivity: 'base'
  }) === 0;

/** The resources a link names that none of the metrics found belongs to. */
export const getUnresolvedResources = (
  resources: Array<ResourceName>,
  metrics: Array<PerformanceMetric>
): Array<ResourceName> =>
  resources.filter(
    ({ hostName, serviceName }) =>
      // a meta service is found by its name or by meta_<id>: the metrics cannot tell which was asked
      hostName !== metaServicesHostName &&
      !metrics.some(
        (metric) =>
          isSameName(metric.hostName, hostName) &&
          (serviceName === undefined ||
            isSameName(metric.serviceName, serviceName))
      )
  );

/** One page of the metrics of the resources named, asked for only when needed. */
const useResourceMetricsPage = ({
  filters,
  page,
  isNeeded
}: {
  filters: Array<string>;
  isNeeded: boolean;
  page: number;
}): {
  data?: ListingModel<PerformanceMetric>;
  error?: unknown;
} => {
  const { data, error } = useFetchQuery<ListingModel<PerformanceMetric>>({
    baseEndpoint: performanceBaseEndpoint,
    decoder: metricsDecoder,
    getEndpoint: () => getMetricsPageEndpoint({ page, resources: filters }),
    getQueryKey: () => ['performance-graphs', 'deep-link', filters, page],
    queryOptions: { enabled: filters.length > 0 && isNeeded }
  });

  return { data, error };
};

/**
 * Draws the hosts and services a link names, in place of the selection: their metrics the user may see, found by
 * exact name, up to maxSelectedMetrics. A link naming nothing the user may see, or whose lookup fails, leaves the
 * selection as it was; one naming resources that cannot be found says which.
 */
const useDeepLink = ({ resources }: DeepLink): void => {
  const { t } = useTranslation();
  const { showWarningMessage } = useSnackbar();
  const clearSelection = useSetAtom(clearSelectionDerivedAtom);
  const replaceSelection = useSetAtom(replaceSelectionDerivedAtom);
  const isApplied = useRef(false);

  const filters = useMemo(() => resources.map(toResourceFilter), [resources]);

  // up to maxSelectedMetrics: three pages at most
  const first = useResourceMetricsPage({ filters, isNeeded: true, page: 1 });
  const total = first.data?.meta.total ?? 0;
  const second = useResourceMetricsPage({
    filters,
    isNeeded: total > maxItemsPerPage,
    page: 2
  });
  const third = useResourceMetricsPage({
    filters,
    isNeeded: total > 2 * maxItemsPerPage,
    page: 3
  });
  const neededPages = Math.min(
    Math.ceil(maxSelectedMetrics / maxItemsPerPage),
    Math.max(1, Math.ceil(total / maxItemsPerPage))
  );
  const pages = [first, second, third].slice(0, neededPages);

  const hasFailed = pages.some(({ error }) => Boolean(error));
  const isLoaded = pages.every(({ data }) => Boolean(data));

  useEffect(() => {
    if (
      filters.length === 0 ||
      isApplied.current ||
      (!isLoaded && !hasFailed)
    ) {
      return;
    }
    isApplied.current = true;
    // the request reported its error itself: the selection is left as it was
    if (hasFailed) {
      return;
    }

    const metrics = pages
      .flatMap(({ data }) => data?.result ?? [])
      .slice(0, maxSelectedMetrics);
    if (metrics.length === 0) {
      showWarningMessage(t(labelLinkNothingFound));

      return;
    }

    clearSelection();
    replaceSelection(metrics);

    // beyond maxSelectedMetrics, a resource left out may well exist: only the cut is told
    const total = first.data?.meta.total ?? 0;
    if (total > maxSelectedMetrics) {
      showWarningMessage(
        t(labelLinkTooManyMetrics, { count: maxSelectedMetrics, total })
      );

      return;
    }

    const unresolved = getUnresolvedResources(resources, metrics);
    if (unresolved.length > 0) {
      showWarningMessage(
        t(labelLinkPartlyFound, {
          names: unresolved.map(toResourceFilter).join(', ')
        })
      );
    }
  }, [filters, isLoaded, hasFailed]);
};

export default useDeepLink;
