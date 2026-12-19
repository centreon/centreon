import { buildHostGroupHealthEndpoint } from './endpoints';

describe('buildHostGroupHealthEndpoint', () => {
  it('lists every host group id as a repeated parameter', () => {
    const endpoint = buildHostGroupHealthEndpoint({ hostGroupIds: [3, 12] });

    const url = new URL(endpoint, window.location.origin);

    expect(url.pathname).toBe('/monitoring/host_groups/health');
    expect(url.searchParams.getAll('host_group_id[]')).toEqual(['3', '12']);
  });

  it('sends no parameter without host group', () => {
    expect(buildHostGroupHealthEndpoint({ hostGroupIds: [] })).toBe(
      '/monitoring/host_groups/health'
    );
  });
});
