// Served by API Platform, under `./api` rather than `./api/latest`.
export const hostGroupHealthBaseEndpoint = './api';

export const hostGroupHealthEndpoint = '/monitoring/host_groups/health';

// The most host groups the endpoint reads at once.
export const maxHostGroups = 20;

export const buildHostGroupHealthEndpoint = ({
  hostGroupIds
}: {
  hostGroupIds: Array<number>;
}): string => {
  const parameters = new URLSearchParams(
    hostGroupIds.map((id) => ['host_group_id[]', String(id)])
  ).toString();

  return parameters
    ? `${hostGroupHealthEndpoint}?${parameters}`
    : hostGroupHealthEndpoint;
};
