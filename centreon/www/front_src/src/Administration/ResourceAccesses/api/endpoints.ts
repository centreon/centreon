export const resourceAccessesBaseEndpoint = './api';

export const resourceAccessesEndpoint = '/administration/resource_accesses';

export const getResourceAccessEndpoint = ({
  id
}: {
  id: number | string;
}): string => `${resourceAccessesEndpoint}/${id}`;

export const duplicateResourceAccessesEndpoint = `${resourceAccessesEndpoint}/_duplicate`;

export const accessGroupsEndpoint = `${resourceAccessesEndpoint}/access_groups`;
export const hostsEndpoint = `${resourceAccessesEndpoint}/hosts`;
export const hostGroupsEndpoint = `${resourceAccessesEndpoint}/host_groups`;
export const serviceGroupsEndpoint = `${resourceAccessesEndpoint}/service_groups`;
export const metaServicesEndpoint = `${resourceAccessesEndpoint}/meta_services`;
export const imageFoldersEndpoint = `${resourceAccessesEndpoint}/image_folders`;
export const pollersEndpoint = `${resourceAccessesEndpoint}/pollers`;
export const hostCategoriesEndpoint = `${resourceAccessesEndpoint}/host_categories`;
export const serviceCategoriesEndpoint = `${resourceAccessesEndpoint}/service_categories`;
