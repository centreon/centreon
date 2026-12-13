import { getDeepLinkResourceEndpoint } from './endpoints';

const endpoints = {
  hosts: '/monitoring/downtimes/hosts',
  services: '/monitoring/downtimes/services'
};

const parse = (endpoint: string): URL =>
  new URL(endpoint, 'https://centreon.example');

describe('getDeepLinkResourceEndpoint', () => {
  it('looks a host up by its id', () => {
    const url = parse(
      getDeepLinkResourceEndpoint({ endpoints, hostId: 10, serviceId: null })
    );

    expect(url.pathname).toBe(endpoints.hosts);
    expect(url.searchParams.get('id')).toBe('10');
    expect(url.searchParams.has('service_id')).toBe(false);
  });

  it('looks a service up by its host and its own id', () => {
    const url = parse(
      getDeepLinkResourceEndpoint({ endpoints, hostId: 10, serviceId: 20 })
    );

    expect(url.pathname).toBe(endpoints.services);
    expect(url.searchParams.get('host_id')).toBe('10');
    expect(url.searchParams.get('service_id')).toBe('20');
    expect(url.searchParams.has('id')).toBe(false);
  });
});
