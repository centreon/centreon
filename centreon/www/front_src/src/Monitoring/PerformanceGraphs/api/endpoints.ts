import { buildListingEndpoint } from '@centreon/ui';

import type { SamplingAggregation, SamplingInterval } from '../Display/models';

/** The Performance graphs operations are served by API Platform, under /api. */
export const performanceBaseEndpoint = './api';

export const hostsEndpoint = '/monitoring/performance/hosts';
export const servicesEndpoint = '/monitoring/performance/services';
export const metricsEndpoint = '/monitoring/performance/metrics';
export const dataEndpoint = '/monitoring/performance/data';

interface QueryParameter {
  name: string;
  value: string | number;
}

const toQueryString = (parameters: Array<QueryParameter>): string =>
  parameters
    .map(
      ({ name, value }) =>
        `${encodeURIComponent(name)}=${encodeURIComponent(String(value))}`
    )
    .join('&');

const idList = (name: string, ids: Array<number>): Array<QueryParameter> =>
  ids.map((id) => ({ name: `${name}[in][]`, value: id }));

const nameFilter = (name: string, search: string): Array<QueryParameter> =>
  search.trim() === '' ? [] : [{ name: `${name}[lk]`, value: search.trim() }];

interface ListParameters {
  itemsPerPage: number;
  search: string;
}

export const getHostsEndpoint = ({
  search,
  itemsPerPage
}: ListParameters): string =>
  `${hostsEndpoint}?${toQueryString([
    ...nameFilter('name', search),
    { name: 'page', value: 1 },
    { name: 'itemsPerPage', value: itemsPerPage }
  ])}`;

export const getServicesEndpoint = ({
  search,
  itemsPerPage,
  hostIds
}: ListParameters & { hostIds: Array<number> }): string =>
  `${servicesEndpoint}?${toQueryString([
    ...idList('host_id', hostIds),
    ...nameFilter('name', search),
    { name: 'page', value: 1 },
    { name: 'itemsPerPage', value: itemsPerPage }
  ])}`;

export const getMetricsEndpoint = ({
  search,
  itemsPerPage,
  serviceIds
}: ListParameters & { serviceIds: Array<number> }): string =>
  `${metricsEndpoint}?${toQueryString([
    ...idList('performance_service_id', serviceIds),
    ...nameFilter('name', search),
    { name: 'page', value: 1 },
    { name: 'itemsPerPage', value: itemsPerPage }
  ])}`;

export const getServicesByNameEndpoint = ({
  hostName,
  serviceName
}: {
  hostName: string;
  serviceName: string;
}): string =>
  `${servicesEndpoint}?${toQueryString([
    ...nameFilter('host_name', hostName),
    ...nameFilter('name', serviceName),
    { name: 'page', value: 1 },
    { name: 'itemsPerPage', value: 100 }
  ])}`;

export interface Sampling {
  aggregation: SamplingAggregation;
  interval: SamplingInterval;
  /** Days and weeks start at midnight in this time zone. */
  timezone: string;
}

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

/** The most items one page of the API holds. */
export const maxItemsPerPage = 100;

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

/** Dashboards are served by the legacy API, under /api/latest. */
export const dashboardsEndpoint = './api/latest/configuration/dashboards';

/** The dashboards whose name contains the search, the first 100 by name. */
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
