// Served by API Platform, under `./api` rather than `./api/latest`.
export const hostGroupHealthBaseEndpoint = './api';

export const hostGroupHealthEndpoint = '/monitoring/host_groups/health';

// Mirrors HostGroupHealthCriteria::MAX_HOST_GROUPS: the endpoint refuses more.
export const maxHostGroups = 20;

export const buildHostGroupHealthEndpoint = ({
  hostGroupIds,
  ignoreHandledProblems
}: {
  hostGroupIds: Array<number>;
  ignoreHandledProblems: boolean;
}): string => {
  const parameters = new URLSearchParams([
    ...hostGroupIds.map((id) => ['host_group_id[]', String(id)]),
    // always sent: the endpoint's default (false) is not the widget's (true)
    ['ignore_handled_problems', String(ignoreHandledProblems)]
  ]).toString();

  return `${hostGroupHealthEndpoint}?${parameters}`;
};
