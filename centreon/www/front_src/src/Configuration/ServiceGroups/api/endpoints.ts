// Served by API Platform at `./api`, like the services. The Core API keeps its
// own `/configuration/services/groups` under `./api/latest`.
export const serviceGroupsBaseEndpoint = './api';

export const serviceGroupsListEndpoint = '/configuration/service_groups';

export const getServiceGroupEndpoint = ({
  id
}: {
  id: number | string;
}): string => `${serviceGroupsListEndpoint}/${id}`;

export const getDuplicateServiceGroupEndpoint = ({
  id
}: {
  id: number | string;
}): string => `${serviceGroupsListEndpoint}/${id}/_duplicate`;
