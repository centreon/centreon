import { buildHostGroupHealthEndpoint } from './endpoints';

const parse = (endpoint: string): URL =>
  new URL(endpoint, window.location.origin);

describe('buildHostGroupHealthEndpoint', () => {
  it('lists every host group id as a repeated parameter', () => {
    const url = parse(
      buildHostGroupHealthEndpoint({
        hostGroupIds: [3, 12],
        ignoreHandledProblems: true
      })
    );

    expect(url.pathname).toBe('/monitoring/host_groups/health');
    expect(url.searchParams.getAll('host_group_id[]')).toEqual(['3', '12']);
  });

  it('sends no host group parameter without host group', () => {
    const url = parse(
      buildHostGroupHealthEndpoint({
        hostGroupIds: [],
        ignoreHandledProblems: true
      })
    );

    expect(url.searchParams.has('host_group_id[]')).toBe(false);
  });

  it.each([true, false])(
    'always sends whether handled problems are ignored: %s',
    (ignoreHandledProblems) => {
      const url = parse(
        buildHostGroupHealthEndpoint({
          hostGroupIds: [3],
          ignoreHandledProblems
        })
      );

      expect(url.searchParams.get('ignore_handled_problems')).toBe(
        String(ignoreHandledProblems)
      );
    }
  );
});
