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

const isError = (
  value: ListingModel<PerformanceMetric> | ResponseError
): value is ResponseError => (value as ResponseError).isError === true;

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
 * The metrics of the given ids the user may still see, in the order of the
 * ids: the others are left out, as the API answers alike for a metric that
 * is gone and one that is no longer granted.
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

export class TooManyMetricsError extends Error {}

/** The API refused to list the metrics: its message says why, for the user. */
export class MetricsRequestError extends Error {}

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
 * The metrics of the given hosts the user may see that bear one of the given
 * names, up to `limit` per name: beyond it, TooManyMetricsError, rather than
 * an endless series of requests. The API searches names by "contains": the
 * exact ones are kept.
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
