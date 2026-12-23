export const menuAccessesBaseEndpoint = './api';

export const menuAccessesEndpoint = '/administration/menu_accesses';

export const getMenuAccessEndpoint = ({
  id
}: {
  id: number | string;
}): string => `${menuAccessesEndpoint}/${id}`;

export const duplicateMenuAccessesEndpoint = `${menuAccessesEndpoint}/_duplicate`;

export const accessGroupsEndpoint = `${menuAccessesEndpoint}/access_groups`;
export const pagesEndpoint = `${menuAccessesEndpoint}/pages`;
