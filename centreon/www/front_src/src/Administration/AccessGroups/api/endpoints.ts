export const accessGroupsBaseEndpoint = './api';

export const accessGroupsEndpoint = '/administration/access_groups';

export const getAccessGroupEndpoint = ({
  id
}: {
  id: number | string;
}): string => `${accessGroupsEndpoint}/${id}`;

export const duplicateAccessGroupsEndpoint = `${accessGroupsEndpoint}/_duplicate`;

// What a group can be linked to.
export const contactsEndpoint = `${accessGroupsEndpoint}/contacts`;
export const contactGroupsEndpoint = `${accessGroupsEndpoint}/contact_groups`;
export const menuAccessesEndpoint = `${accessGroupsEndpoint}/menu_accesses`;
export const actionAccessesEndpoint = `${accessGroupsEndpoint}/action_accesses`;
export const resourceAccessesEndpoint = `${accessGroupsEndpoint}/resource_accesses`;
