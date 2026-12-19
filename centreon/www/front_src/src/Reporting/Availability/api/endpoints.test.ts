import {
  getMembersEndpoint,
  getPickerEndpoint,
  getServiceEndpoint,
  withPeriod
} from './endpoints';

describe('availability endpoints', () => {
  it('asks for a report over a preset or over days', () => {
    expect(
      withPeriod({
        endpoint: getServiceEndpoint({ hostId: 14, serviceId: 26 }),
        period: { preset: 'last_7_days' }
      })
    ).toBe('/reporting/availability/hosts/14/services/26?period=last_7_days');
    expect(
      withPeriod({
        endpoint: '/reporting/availability/host_groups/3',
        period: { end: '2026-11-08', start: '2026-11-02' }
      })
    ).toBe(
      '/reporting/availability/host_groups/3?start=2026-11-02&end=2026-11-08'
    );
  });

  it('pages, sorts and filters the members, sending a filter only when set', () => {
    const parameters = {
      endpoint: '/reporting/availability/host_groups/3/hosts',
      limit: 10,
      page: 2,
      period: { preset: 'yesterday' as const },
      sortField: 'undetermined',
      sortOrder: 'desc' as const
    };

    expect(getMembersEndpoint({ ...parameters, search: '' })).toBe(
      '/reporting/availability/host_groups/3/hosts?page=2&itemsPerPage=10&sort[undetermined]=desc&period=yesterday'
    );
    expect(getMembersEndpoint({ ...parameters, search: 'web 1' })).toBe(
      '/reporting/availability/host_groups/3/hosts?page=2&itemsPerPage=10&sort[undetermined]=desc&period=yesterday&name[lk]=web%201'
    );
  });

  it('asks a picker for the typed name', () => {
    const getEndpoint = getPickerEndpoint('/reporting/availability/hosts');

    expect(getEndpoint({ page: 1 })).toBe(
      '/reporting/availability/hosts?page=1&itemsPerPage=30'
    );
    expect(
      getEndpoint({
        page: 2,
        search: {
          conditions: [{ values: { $ni: [3] } }, { values: { $lk: '%web%' } }]
        }
      })
    ).toBe('/reporting/availability/hosts?page=2&itemsPerPage=30&name[lk]=web');
  });
});
