import { buildListingEndpoint } from '@centreon/ui';

import type { Resource } from '../../../models';
import { getResourcesSearchQueryParameters } from '../../../utils';

export const resourcesEndpoint = '/monitoring/resources';
export const metricsEndpoint = '/monitoring/dashboard/metrics/performances';

export const maxHosts = 60;
export const maxServices = 1000;
export const maxMetrics = 5000;

export const buildHostsEndpoint = (resources: Array<Resource>): string => {
  const { resourcesCustomParameters, resourcesSearchConditions } =
    getResourcesSearchQueryParameters(resources);

  return buildListingEndpoint({
    baseEndpoint: resourcesEndpoint,
    customQueryParameters: [
      { name: 'types', value: ['host'] },
      ...resourcesCustomParameters
    ],
    parameters: {
      limit: maxHosts,
      page: 1,
      search:
        resourcesSearchConditions.length > 0
          ? { conditions: resourcesSearchConditions }
          : undefined,
      sort: { name: 'ASC' }
    }
  });
};

export const buildServicesEndpoint = (hostIds: Array<number>): string =>
  buildListingEndpoint({
    baseEndpoint: resourcesEndpoint,
    customQueryParameters: [{ name: 'types', value: ['service'] }],
    parameters: {
      limit: maxServices,
      page: 1,
      search: { lists: [{ field: 'parent_id', values: hostIds }] },
      sort: { name: 'ASC' }
    }
  });

export const buildMetricsEndpoint = (hostIds: Array<number>): string =>
  buildListingEndpoint({
    baseEndpoint: metricsEndpoint,
    parameters: {
      limit: maxMetrics,
      page: 1,
      search: { lists: [{ field: 'host.id', values: hostIds }] }
    }
  });
