import {
  type BuildListingEndpointParameters,
  buildListingEndpoint,
  type QueryParameter
} from '@centreon/ui';

import type { Filters, SortField, SortOrder } from '../models';
import { allStatuses } from '../utils';

export const downtimesEndpoint = '/monitoring/downtimes';

export const getDowntimeEndpoint = ({ id }: { id: number }): string =>
  `${downtimesEndpoint}/${id}`;

// The form's own selectors: granted with the right to schedule downtimes on
// hosts (hosts, host groups, pollers) or on services (services, service
// groups), they offer what the user may see.
export const downtimeHostsEndpoint = `${downtimesEndpoint}/hosts`;
export const downtimeServicesEndpoint = `${downtimesEndpoint}/services`;
export const downtimeHostGroupsEndpoint = `${downtimesEndpoint}/host-groups`;
export const downtimeServiceGroupsEndpoint = `${downtimesEndpoint}/service-groups`;
export const downtimePollersEndpoint = `${downtimesEndpoint}/pollers`;

interface DowntimesEndpointParameters {
  filters: Filters;
  limit: number;
  page: number;
  sortField: SortField;
  sortOrder: SortOrder;
}

// A text filter is only sent when it holds something: an empty one would
// narrow nothing and only make the URL longer.
export const getFilterQueryParameters = (
  filters: Filters
): Array<QueryParameter> => {
  const texts: Array<[string, string]> = [
    ['search', filters.search],
    ['host_name[lk]', filters.hostName],
    ['service_name[lk]', filters.serviceName],
    ['author[lk]', filters.author],
    ['comment[lk]', filters.comment]
  ];

  const textParameters = texts
    .map(([name, value]) => ({ name, value: value.trim() }))
    .filter(({ value }) => value !== '');

  // Both kinds, or none, keep every downtime.
  const typeParameters =
    filters.types.length === 1
      ? [{ name: 'type', value: filters.types[0] }]
      : [];

  // Sent even with the default statuses. When none is picked, every status is
  // sent: left out, the API would list the active downtimes only.
  const statuses = allStatuses.filter(
    (status) =>
      filters.statuses.length === 0 || filters.statuses.includes(status)
  );
  const statusParameters = [{ name: 'status', value: statuses.join(',') }];

  const recurrenceParameters =
    filters.recurrence === 'all'
      ? []
      : [
          {
            name: 'recurrent',
            value: String(filters.recurrence === 'recurrent')
          }
        ];

  return [
    ...textParameters,
    ...typeParameters,
    ...statusParameters,
    ...recurrenceParameters
  ];
};

export const getDowntimesEndpoint = ({
  filters,
  limit,
  page,
  sortField,
  sortOrder
}: DowntimesEndpointParameters): string =>
  buildListingEndpoint({
    apiFormat: 'JSON-LD',
    baseEndpoint: downtimesEndpoint,
    customQueryParameters: getFilterQueryParameters(filters),
    parameters: {
      limit,
      page,
      sort: { [sortField]: sortOrder }
    } as BuildListingEndpointParameters['parameters']
  });
