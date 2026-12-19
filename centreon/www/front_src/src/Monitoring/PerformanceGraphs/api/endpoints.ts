import { buildListingEndpoint } from '@centreon/ui';

import type { SamplingAggregation, SamplingInterval } from '../Display/models';

/** The Performance graphs operations are served by API Platform, under /api rather than the legacy /api/latest. */
export const performanceBaseEndpoint = './api';

export const hostsEndpoint = '/monitoring/performance/hosts';
export const servicesEndpoint = '/monitoring/performance/services';
export const metricsEndpoint = '/monitoring/performance/metrics';
export const dataEndpoint = '/monitoring/performance/data';

interface QueryParameter {
  name: string;
  value: string | number;
}

/**
 * Builds the query string by hand: API Platform filters repeat a key per value (`host_id[in][]=1&host_id[in][]=2`),
 * which the Centreon listing helpers, built for the legacy `search` JSON parameter, do not produce.
 */
const toQueryString = (parameters: Array<QueryParameter>): string =>
  parameters
    .map(
      ({ name, value }) =>
        `${encodeURIComponent(name)}=${encodeURIComponent(String(value))}`
    )
    .join('&');

/** An `in` filter on ids, one parameter per id. */
const idList = (name: string, ids: Array<number>): Array<QueryParameter> =>
  ids.map((id) => ({ name: `${name}[in][]`, value: id }));

/** A "contains" filter on a name, sent only when the search holds something. */
const nameFilter = (name: string, search: string): Array<QueryParameter> =>
  search.trim() === '' ? [] : [{ name: `${name}[lk]`, value: search.trim() }];

interface ListParameters {
  itemsPerPage: number;
  /** From 1. */
  page: number;
  search: string;
}

/** A page of the hosts the user may draw metrics of, filtered by name. */
export const getHostsEndpoint = ({
  search,
  itemsPerPage,
  page
}: ListParameters): string =>
  `${hostsEndpoint}?${toQueryString([
    ...nameFilter('name', search),
    { name: 'page', value: page },
    { name: 'itemsPerPage', value: itemsPerPage }
  ])}`;

/** A page of the services of the selected hosts, filtered by name. */
export const getServicesEndpoint = ({
  search,
  itemsPerPage,
  hostIds,
  page
}: ListParameters & { hostIds: Array<number> }): string =>
  `${servicesEndpoint}?${toQueryString([
    ...idList('host_id', hostIds),
    ...nameFilter('name', search),
    { name: 'page', value: page },
    { name: 'itemsPerPage', value: itemsPerPage }
  ])}`;

/** A page of the metrics of the selected services (performance service ids), filtered by name. */
export const getMetricsEndpoint = ({
  search,
  itemsPerPage,
  serviceIds,
  page
}: ListParameters & { serviceIds: Array<number> }): string =>
  `${metricsEndpoint}?${toQueryString([
    ...idList('performance_service_id', serviceIds),
    ...nameFilter('name', search),
    { name: 'page', value: page },
    { name: 'itemsPerPage', value: itemsPerPage }
  ])}`;

/** How the API cuts the period into intervals and sums each one up into one point. */
export interface Sampling {
  aggregation: SamplingAggregation;
  interval: SamplingInterval;
  /** Days and weeks start at midnight in this time zone. */
  timezone: string;
}

/**
 * The series of the given metrics over a period. 'auto', the data as stored, is the default of the API: the sampling
 * parameters are sent only for a fixed interval.
 */
export const getDataEndpoint = ({
  metricIds,
  start,
  end,
  sampling
}: {
  end: string;
  metricIds: Array<number>;
  sampling?: Sampling;
  start: string;
}): string =>
  `${dataEndpoint}?${toQueryString([
    ...metricIds.map((id) => ({ name: 'metric_id[]', value: id })),
    { name: 'start', value: start },
    { name: 'end', value: end },
    ...(sampling && sampling.interval !== 'auto'
      ? [
          { name: 'interval', value: sampling.interval },
          { name: 'aggregation', value: sampling.aggregation },
          { name: 'timezone', value: sampling.timezone }
        ]
      : [])
  ])}`;

export const savedGraphsEndpoint = '/monitoring/performance/saved_graphs';

export const getSavedGraphEndpoint = (id: number): string =>
  `${savedGraphsEndpoint}/${id}`;

/** The most items API Platform returns in one page; larger lists are read page by page. */
export const maxItemsPerPage = 100;

/**
 * One page of metrics filtered by ids, hosts, resource names or metric name, used to look metrics up outside the
 * picker: opening a saved graph, a deep link, adding to a dashboard.
 */
export const getMetricsPageEndpoint = ({
  metricIds = [],
  hostIds = [],
  resources = [],
  name = '',
  page
}: {
  hostIds?: Array<number>;
  metricIds?: Array<number>;
  name?: string;
  page: number;
  /** "<host>" or "<host>;<service>", names matched exactly. */
  resources?: Array<string>;
}): string =>
  `${metricsEndpoint}?${toQueryString([
    ...idList('id', metricIds),
    ...idList('host_id', hostIds),
    ...resources.map((value) => ({ name: 'resource[in][]', value })),
    ...nameFilter('name', name),
    { name: 'page', value: page },
    { name: 'itemsPerPage', value: maxItemsPerPage }
  ])}`;

/**
 * One page of the metrics of a host, by its id or by its name (case, accents and trailing spaces ignored, wildcards
 * literal). The API leaves out what the user may not see, so a host they may not see answers as an unknown one.
 */
export const getHostMetricsEndpoint = ({
  host,
  page
}: {
  host: { id: number } | { name: string };
  page: number;
}): string =>
  'id' in host
    ? getMetricsPageEndpoint({ hostIds: [host.id], page })
    : getMetricsPageEndpoint({ page, resources: [host.name] });

/** Dashboards are served by the legacy API, under /api/latest, with its own listing format. */
export const dashboardsEndpoint = './api/latest/configuration/dashboards';

/** The dashboards whose name matches the search, the first 100 by name: enough for an autocomplete. */
export const getDashboardsEndpoint = (search: string): string =>
  buildListingEndpoint({
    baseEndpoint: dashboardsEndpoint,
    parameters: {
      limit: 100,
      page: 1,
      search:
        search.trim() === ''
          ? undefined
          : { regex: { fields: ['name'], value: search.trim() } },
      sort: { name: 'ASC' }
    }
  });

export const statusHistoryEndpoint = '/monitoring/performance/status_history';

/** The hard states of the given services (performance service ids) over the chart period. */
export const getStatusHistoryEndpoint = ({
  serviceIds,
  start,
  end
}: {
  end: string;
  serviceIds: Array<number>;
  start: string;
}): string =>
  `${statusHistoryEndpoint}?${toQueryString([
    ...serviceIds.map((id) => ({
      name: 'performance_service_id[]',
      value: id
    })),
    { name: 'start', value: start },
    { name: 'end', value: end }
  ])}`;
