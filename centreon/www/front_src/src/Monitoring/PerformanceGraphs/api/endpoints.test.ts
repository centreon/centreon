import {
  getDataEndpoint,
  getHostMetricsEndpoint,
  getMetricsEndpoint,
  getServicesEndpoint
} from './endpoints';

describe('endpoints', () => {
  it('sends ids as "in" lists and the search as a "lk" filter', () => {
    expect(
      decodeURIComponent(
        getServicesEndpoint({
          hostIds: [3, 7],
          itemsPerPage: 100,
          page: 2,
          search: ' ping '
        })
      )
    ).toBe(
      '/monitoring/performance/services?host_id[in][]=3&host_id[in][]=7&name[lk]=ping&page=2&itemsPerPage=100'
    );
  });

  it('leaves the search out when it is blank', () => {
    expect(
      getMetricsEndpoint({
        itemsPerPage: 50,
        page: 1,
        search: '  ',
        serviceIds: [9]
      })
    ).not.toContain('name');
  });

  it('encodes the time window', () => {
    expect(
      getDataEndpoint({
        end: '2026-12-10T08:00:00.000Z',
        metricIds: [1, 2],
        start: '2026-12-09T08:00:00.000Z'
      })
    ).toBe(
      '/monitoring/performance/data?metric_id%5B%5D=1&metric_id%5B%5D=2&start=2026-12-09T08%3A00%3A00.000Z&end=2026-12-10T08%3A00%3A00.000Z'
    );
  });

  it('lists the metrics of a host by its id, or by its name, as given', () => {
    expect(
      decodeURIComponent(getHostMetricsEndpoint({ host: { id: 12 }, page: 3 }))
    ).toBe(
      '/monitoring/performance/metrics?host_id[in][]=12&page=3&itemsPerPage=100'
    );
    expect(
      decodeURIComponent(
        getHostMetricsEndpoint({ host: { name: 'web 01' }, page: 1 })
      )
    ).toBe(
      '/monitoring/performance/metrics?resource[in][]=web 01&page=1&itemsPerPage=100'
    );
  });
});
