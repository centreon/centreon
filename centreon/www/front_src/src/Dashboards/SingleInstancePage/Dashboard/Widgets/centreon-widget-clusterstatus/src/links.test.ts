import { getHostGroupHostsUrl, getHostUrl } from './links';

const getQueryParameter = (url: string, name: string): unknown =>
  JSON.parse(
    new URL(url, window.location.origin).searchParams.get(name) as string
  ) as unknown;

describe('links', () => {
  it('opens Resources Status on the host, its details panel open', () => {
    const url = getHostUrl({ id: 12, name: 'web-01' });

    expect(url.startsWith('/monitoring/resources?')).toBe(true);
    expect(getQueryParameter(url, 'filter')).toMatchObject({
      criterias: expect.arrayContaining([
        { name: 'parent_name', value: [{ id: '\\bweb-01\\b', name: 'web-01' }] }
      ])
    });
    expect(getQueryParameter(url, 'details')).toMatchObject({
      id: 12,
      uuid: 'h12'
    });
  });

  it('opens Resources Status on the hosts of the host group', () => {
    const url = getHostGroupHostsUrl({ id: 3, name: 'Linux' });

    expect(getQueryParameter(url, 'details')).toBeNull();
    expect(getQueryParameter(url, 'filter')).toMatchObject({
      criterias: expect.arrayContaining([
        { name: 'resource_types', value: [{ id: 'host', name: 'Host' }] },
        { name: 'host_group', value: [{ id: 'Linux', name: 'Linux' }] }
      ])
    });
  });
});
