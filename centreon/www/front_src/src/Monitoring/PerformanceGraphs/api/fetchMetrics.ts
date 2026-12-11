/**
 * Metric lookups that are not tied to a component render, so plain promises over customFetch rather than
 * useFetchQuery: they run once, on a click, and may span several pages.
 */
import {
  customFetch,
  type ListingModel,
  type ResponseError
} from '@centreon/ui';

import type { PerformanceMetric } from '../models';
import { metricsDecoder } from './decoders';
import {
  getMetricsPageEndpoint,
  maxItemsPerPage,
  performanceBaseEndpoint
} from './endpoints';

/** customFetch resolves, rather than rejects, with a ResponseError when the request fails. */
const isError = (
  value: ListingModel<PerformanceMetric> | ResponseError
): value is ResponseError => (value as ResponseError).isError === true;

/** One page of metrics; a failed request throws MetricsRequestError with the message of the API. */
const fetchPage = async ({
  hostIds,
  metricIds,
  name,
  page
}: {
  hostIds?: Array<number>;
  metricIds?: Array<number>;
  name?: string;
  page: number;
}): Promise<ListingModel<PerformanceMetric>> => {
  const result = await customFetch<ListingModel<PerformanceMetric>>({
    baseEndpoint: performanceBaseEndpoint,
    decoder: metricsDecoder,
    endpoint: getMetricsPageEndpoint({ hostIds, metricIds, name, page })
  });

  if (isError(result)) {
    throw new MetricsRequestError(result.message);
  }

  return result;
};

const chunk = <T>(items: Array<T>, size: number): Array<Array<T>> =>
  Array.from({ length: Math.ceil(items.length / size) }, (_, index) =>
    items.slice(index * size, (index + 1) * size)
  );

/**
 * The metrics of the given ids the user may still see, in the order of the ids, asked for in batches of a page. The
 * others are left out without telling why: the API answers alike for a metric deleted and one no longer granted.
 */
export const fetchMetricsByIds = async (
  metricIds: Array<number>
): Promise<Array<PerformanceMetric>> => {
  const pages = await Promise.all(
    chunk(metricIds, maxItemsPerPage).map((ids) =>
      fetchPage({ metricIds: ids, page: 1 })
    )
  );
  const found = new Map(
    pages.flatMap(({ result }) => result).map((metric) => [metric.id, metric])
  );

  return metricIds.flatMap((id) => {
    const metric = found.get(id);

    return metric ? [metric] : [];
  });
};

/** More metrics match than the caller's limit: working out the exact list would take too many requests. */
export class TooManyMetricsError extends Error {}

/** The API refused to list the metrics: its message says why, for the user. */
export class MetricsRequestError extends Error {}

/** Every page of the metrics of the hosts whose name contains `name`, or TooManyMetricsError past `limit`. */
const fetchAllPages = async ({
  hostIds,
  name,
  limit
}: {
  hostIds: Array<number>;
  limit: number;
  name: string;
}): Promise<Array<PerformanceMetric>> => {
  const first = await fetchPage({ hostIds, name, page: 1 });
  const total = first.meta.total;

  if (total > limit) {
    throw new TooManyMetricsError();
  }

  const others = await Promise.all(
    Array.from(
      { length: Math.max(0, Math.ceil(total / maxItemsPerPage) - 1) },
      (_, index) => fetchPage({ hostIds, name, page: index + 2 })
    )
  );

  return [first, ...others].flatMap(({ result }) => result);
};

/**
 * The metrics of the given hosts the user may see that bear exactly one of the given names, up to `limit` per name:
 * past it, TooManyMetricsError rather than an open-ended series of requests. The API filters names with "contains",
 * so "cpu" also returns "cpu_steal": only exact matches are kept.
 */
export const fetchMetricsOnHostsByName = async ({
  hostIds,
  names,
  limit
}: {
  hostIds: Array<number>;
  limit: number;
  names: Array<string>;
}): Promise<Array<PerformanceMetric>> => {
  const byName = await Promise.all(
    [...new Set(names)].map(async (name) =>
      (await fetchAllPages({ hostIds, limit, name })).filter(
        (metric) => metric.name === name
      )
    )
  );

  return byName.flat();
};
