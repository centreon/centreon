import {
  type BuildListingEndpointParameters,
  buildListingEndpoint,
  type QueryParameter
} from '@centreon/ui';

import type { Filters, SortField, SortOrder } from '../models';

// Comments are served by API Platform at `./api`, not the legacy `./api/latest`.
export const monitoringBaseEndpoint = './api';

export const commentsEndpoint = '/monitoring/comments';

export const getCommentEndpoint = ({ id }: { id: number }): string =>
  `${commentsEndpoint}/${id}`;

// The form's own selectors: granted with the right to comment, they offer the
// enabled hosts and services the user may see.
export const commentHostsEndpoint = `${commentsEndpoint}/hosts`;
export const commentServicesEndpoint = `${commentsEndpoint}/services`;

interface CommentsEndpointParameters {
  filters: Filters;
  limit: number;
  page: number;
  sortField: SortField;
  sortOrder: SortOrder;
}

// A filter is only sent when it holds something: an empty one would narrow
// nothing and only make the URL longer.
export const getFilterQueryParameters = (
  filters: Filters
): Array<QueryParameter> => {
  const texts: Array<[string, string]> = [
    ['search', filters.search],
    ['host_name[lk]', filters.hostName],
    ['service_name[lk]', filters.serviceName],
    ['author[lk]', filters.author],
    ['text[lk]', filters.text]
  ];

  const textParameters = texts
    .map(([name, value]) => ({ name, value: value.trim() }))
    .filter(({ value }) => value !== '');

  // Both kinds, or none, keep every comment.
  const typeParameters =
    filters.types.length === 1
      ? [{ name: 'type', value: filters.types[0] }]
      : [];

  const persistentParameters = filters.persistentOnly
    ? [{ name: 'persistent', value: 'true' }]
    : [];

  return [...textParameters, ...typeParameters, ...persistentParameters];
};

export const getCommentsEndpoint = ({
  filters,
  limit,
  page,
  sortField,
  sortOrder
}: CommentsEndpointParameters): string =>
  buildListingEndpoint({
    apiFormat: 'JSON-LD',
    baseEndpoint: commentsEndpoint,
    customQueryParameters: getFilterQueryParameters(filters),
    parameters: {
      limit,
      page,
      sort: { [sortField]: sortOrder }
    } as BuildListingEndpointParameters['parameters']
  });
