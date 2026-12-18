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

// The form's selectors, granted by the service group write right. `search`
// matches the host or the service name, or the host template or the service
// template name.
export const serviceGroupServicesEndpoint =
  '/configuration/service_groups/services';

export const serviceGroupServiceTemplatesEndpoint =
  '/configuration/service_groups/service_templates';

// Cloud only. The Core API, under the default `./api/latest`, as on Host
// Groups.
export const resourceAccessRulesEndpoint =
  '/administration/resource-access/rules';
