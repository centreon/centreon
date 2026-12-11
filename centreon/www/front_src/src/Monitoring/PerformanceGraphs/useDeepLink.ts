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

/**
 * Compares names as the database collation does, ignoring case, accents and trailing spaces, so that a resource the
 * API matched is not reported as not found because the link spelled it differently.
 */
const isSameName = (first: string, second: string): boolean =>
  first.trimEnd().localeCompare(second.trimEnd(), undefined, {
    sensitivity: 'base'
  }) === 0;

/** The resources a link names that none of the metrics found belongs to, to tell the user which were not found. */
export const getUnresolvedResources = (
  resources: Array<ResourceName>,
  metrics: Array<PerformanceMetric>
): Array<ResourceName> =>
  resources.filter(
    ({ hostName, serviceName }) =>
      // the API finds a meta service by its name or by meta_<id>, and the metrics carry only one of them: it is never
      // reported as not found, rather than reported wrongly
      hostName !== metaServicesHostName &&
      !metrics.some(
        (metric) =>
          isSameName(metric.hostName, hostName) &&
          (serviceName === undefined ||
            isSameName(metric.serviceName, serviceName))
      )
  );

/** One page of the metrics of the resources named; the request is sent only when `isNeeded`. */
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
 * Replaces the selection with every metric of the hosts and services a link names, as far as the user may see them,
 * up to maxSelectedMetrics, once. Side effects, through snackbars: a link matching nothing leaves the selection as it
 * was and says so; one matching too many metrics draws the first ones and says how many were cut; one matching only
 * some resources names the others. A failed lookup leaves the selection as it was, the request having reported the
 * error itself.
 */
const useDeepLink = ({ resources }: DeepLink): void => {
  const { t } = useTranslation();
  const { showWarningMessage } = useSnackbar();
  const clearSelection = useSetAtom(clearSelectionDerivedAtom);
  const replaceSelection = useSetAtom(replaceSelectionDerivedAtom);
  const isApplied = useRef(false);

  const filters = useMemo(() => resources.map(toResourceFilter), [resources]);

  // Hooks cannot be called in a loop: maxSelectedMetrics (300) over maxItemsPerPage (100) gives three pages at most,
  // each asked for only if the total of the first one says it exists.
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
    // useFetchQuery has shown the error in a snackbar: the selection is left as it was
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

    // Past maxSelectedMetrics, a resource missing from the metrics may just have been cut off: only the cut is told,
    // not resources wrongly reported as not found.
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
