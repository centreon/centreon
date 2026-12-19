import { buildListingEndpoint } from '@centreon/ui';

import type { PeriodQuery, SortOrder } from '../models';

// Served by API Platform at `./api`, not the legacy `./api/latest`.
export const availabilityBaseEndpoint = './api';

const reportingEndpoint = '/reporting/availability';

export const hostsEndpoint = `${reportingEndpoint}/hosts`;
export const hostGroupsEndpoint = `${reportingEndpoint}/host_groups`;
export const serviceGroupsEndpoint = `${reportingEndpoint}/service_groups`;

export const getHostEndpoint = (hostId: number): string =>
  `${hostsEndpoint}/${hostId}`;

export const getHostServicesEndpoint = (hostId: number): string =>
  `${getHostEndpoint(hostId)}/services`;

export const getServiceEndpoint = ({
  hostId,
  serviceId
}: {
  hostId: number;
  serviceId: number;
}): string => `${getHostServicesEndpoint(hostId)}/${serviceId}`;

export const getHostGroupEndpoint = (hostGroupId: number): string =>
  `${hostGroupsEndpoint}/${hostGroupId}`;

export const getServiceGroupEndpoint = (serviceGroupId: number): string =>
  `${serviceGroupsEndpoint}/${serviceGroupId}`;

export const getPeriodParameters = (
  period: PeriodQuery
): Array<{ name: string; value: string }> =>
  'preset' in period
    ? [{ name: 'period', value: period.preset }]
    : [
        { name: 'start', value: period.start },
        { name: 'end', value: period.end }
      ];

export const toQueryString = (
  parameters: Array<{ name: string; value: string | number }>
): string =>
  parameters
    .map(
      ({ name, value }) =>
        `${encodeURIComponent(name)}=${encodeURIComponent(value)}`
    )
    .join('&');

// A report, its days or its export, over the period.
export const withPeriod = ({
  endpoint,
  period
}: {
  endpoint: string;
  period: PeriodQuery;
}): string => `${endpoint}?${toQueryString(getPeriodParameters(period))}`;

interface MembersEndpointParameters {
  endpoint: string;
  limit: number;
  page: number;
  period: PeriodQuery;
  search: string;
  sortField: string;
  sortOrder: SortOrder;
}

// The members of a report, paged, sorted and filtered by the API.
export const getMembersEndpoint = ({
  endpoint,
  limit,
  page,
  period,
  search,
  sortField,
  sortOrder
}: MembersEndpointParameters): string =>
  buildListingEndpoint({
    apiFormat: 'JSON-LD',
    baseEndpoint: endpoint,
    customQueryParameters: [
      ...getPeriodParameters(period),
      // a parameter is sent only when it carries a value
      ...(search.trim() === '' ? [] : [{ name: 'name[lk]', value: search }])
    ],
    parameters: { limit, page, sort: { [sortField]: sortOrder } }
  });

// The pickers: the enabled resources the user may report on, by name.
export const getPickerEndpoint =
  (
    endpoint: string,
    fixedParameters: Array<{ name: string; value: string }> = []
  ) =>
  ({
    page,
    search
  }: {
    page: number;
    search?: {
      conditions?: Array<{ values?: Record<string, unknown> }>;
    };
  }): string => {
    // Once a value is selected the autocomplete prepends a `$ni` condition
    // excluding it, so the typed text is not necessarily the first one.
    const searchedValue = search?.conditions
      ?.map((condition) => condition?.values?.$lk)
      .find((value): value is string => typeof value === 'string');

    return buildListingEndpoint({
      apiFormat: 'JSON-LD',
      baseEndpoint: endpoint,
      customQueryParameters: [
        ...fixedParameters,
        // the autocomplete wraps the typed text in `%`
        ...(searchedValue
          ? [{ name: 'name[lk]', value: searchedValue.slice(1, -1) }]
          : [])
      ],
      parameters: { limit: 30, page }
    });
  };
