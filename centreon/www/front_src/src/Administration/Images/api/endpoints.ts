import {
  type BuildListingEndpointParameters,
  buildListingEndpoint,
  type QueryParameter
} from '@centreon/ui';

import type { Filters, SortField, SortOrder } from '../models';

// Served by API Platform at `./api`, not the legacy `./api/latest`.
export const imagesBaseEndpoint = './api';

export const imagesEndpoint = '/administration/images';
export const getImageEndpoint = ({ id }: { id: number }): string =>
  `${imagesEndpoint}/${id}`;

export const foldersEndpoint = `${imagesEndpoint}/folders`;
export const getFolderEndpoint = ({ id }: { id: number }): string =>
  `${foldersEndpoint}/${id}`;

export const synchronizationEndpoint = `${imagesEndpoint}/synchronization`;

// Where the files are posted, one per request: see api/upload.ts.
export const uploadEndpoint = `${imagesBaseEndpoint}${imagesEndpoint}`;

interface ImagesEndpointParameters {
  filters: Filters;
  limit: number;
  page: number;
  sortField: SortField;
  sortOrder: SortOrder;
}

// A filter is only sent when it holds something.
export const getFilterQueryParameters = (
  filters: Filters
): Array<QueryParameter> => [
  ...(filters.search.trim() === ''
    ? []
    : [{ name: 'search', value: filters.search.trim() }]),
  ...(filters.folderId === null
    ? []
    : [{ name: 'folder_id', value: filters.folderId }])
];

// Sorted by folder, the images of a folder follow one another by name: the
// listing groups them under their folder.
export const getImagesEndpoint = ({
  filters,
  limit,
  page,
  sortField,
  sortOrder
}: ImagesEndpointParameters): string =>
  buildListingEndpoint({
    apiFormat: 'JSON-LD',
    baseEndpoint: imagesEndpoint,
    customQueryParameters: [
      ...(sortField === 'folder' ? [{ name: 'sort[name]', value: 'asc' }] : []),
      ...getFilterQueryParameters(filters)
    ],
    parameters: {
      limit,
      page,
      sort: { [sortField]: sortOrder }
    } as BuildListingEndpointParameters['parameters']
  });

// Every folder the user sees, at most the largest page the API serves.
export const maxFolders = 100;

export const getFoldersEndpoint = (): string =>
  buildListingEndpoint({
    apiFormat: 'JSON-LD',
    baseEndpoint: foldersEndpoint,
    parameters: {
      limit: maxFolders,
      page: 1,
      sort: { name: 'asc' }
    } as BuildListingEndpointParameters['parameters']
  });
