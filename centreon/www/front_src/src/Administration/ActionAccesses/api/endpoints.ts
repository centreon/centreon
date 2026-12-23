export const actionAccessesBaseEndpoint = './api';

export const actionAccessesEndpoint = '/administration/action_accesses';

export const getActionAccessEndpoint = ({
  id
}: {
  id: number | string;
}): string => `${actionAccessesEndpoint}/${id}`;

export const duplicateActionAccessesEndpoint = `${actionAccessesEndpoint}/_duplicate`;

export const accessGroupsEndpoint = `${actionAccessesEndpoint}/access_groups`;
export const actionsEndpoint = `${actionAccessesEndpoint}/actions`;
