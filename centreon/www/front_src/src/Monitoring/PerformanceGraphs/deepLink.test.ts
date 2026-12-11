import { getPerformanceGraphsUrl, parseDeepLink } from './deepLink';

describe('parseDeepLink', () => {
  it('takes a service and a range', () => {
    expect(
      parseDeepLink(
        '?host=central&service=Ping&start=2026-12-10T08:00:00.000Z&end=2026-12-10T10:00:00.000Z'
      )
    ).toEqual({
      period: {
        end: new Date('2026-12-10T10:00:00.000Z'),
        start: new Date('2026-12-10T08:00:00.000Z')
      },
      resources: [{ hostName: 'central', serviceName: 'Ping' }]
    });
  });

  it('takes hosts alone, for every service of them', () => {
    expect(parseDeepLink('?host=web-01&host=db-01').resources).toEqual([
      { hostName: 'web-01' },
      { hostName: 'db-01' }
    ]);
  });

  it('takes the parameters of the legacy Graphs page', () => {
    expect(
      parseDeepLink(
        '?mode=0&end=1796986632&start=1796900232&svc_id=central-localhost%3BPing'
      )
    ).toEqual({
      period: {
        end: new Date(1796986632 * 1000),
        start: new Date(1796900232 * 1000)
      },
      resources: [{ hostName: 'central-localhost', serviceName: 'Ping' }]
    });
  });

  it('takes several legacy services, hosts alone, and service names holding a semicolon', () => {
    expect(
      parseDeepLink('?svc_id=web-01;Ping,db-01;Disk;C:,app-01,;nohost,web-01;')
        .resources
    ).toEqual([
      { hostName: 'web-01', serviceName: 'Ping' },
      { hostName: 'db-01', serviceName: 'Disk;C:' },
      { hostName: 'app-01' }
    ]);
  });

  it('names each resource once', () => {
    expect(
      parseDeepLink('?host=web-01&service=Ping&svc_id=web-01;Ping').resources
    ).toEqual([{ hostName: 'web-01', serviceName: 'Ping' }]);
  });

  it('takes no range that ends before it starts, or that is not a date', () => {
    expect(parseDeepLink('?start=200&end=100').period).toBeNull();
    expect(parseDeepLink('?start=abc&end=100').period).toBeNull();
    expect(parseDeepLink('').period).toBeNull();
  });
});

describe('getPerformanceGraphsUrl', () => {
  it('names the service and the range as the page reads them', () => {
    const url = getPerformanceGraphsUrl({
      end: new Date('2026-12-10T10:00:00.000Z'),
      hostName: 'central',
      serviceName: 'Ping',
      start: new Date('2026-12-10T08:00:00.000Z')
    });

    expect(url).toBe(
      '/monitoring/performances/graphs?end=2026-12-10T10%3A00%3A00.000Z&host=central&service=Ping&start=2026-12-10T08%3A00%3A00.000Z'
    );
    expect(parseDeepLink(url.slice(url.indexOf('?')))).toEqual({
      period: {
        end: new Date('2026-12-10T10:00:00.000Z'),
        start: new Date('2026-12-10T08:00:00.000Z')
      },
      resources: [{ hostName: 'central', serviceName: 'Ping' }]
    });
  });
});
