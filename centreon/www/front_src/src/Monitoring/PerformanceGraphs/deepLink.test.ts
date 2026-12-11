import { getPerformanceGraphsUrl, parseDeepLink } from './deepLink';

describe('parseDeepLink', () => {
  it('takes the parameters of the legacy Graphs page', () => {
    expect(
      parseDeepLink(
        '?p=204&end=1796986632&mode=0&start=1796900232&svc_id=central-localhost%3BPing'
      )
    ).toEqual({
      period: {
        end: new Date(1796986632 * 1000),
        start: new Date(1796900232 * 1000)
      },
      services: [{ hostName: 'central-localhost', serviceName: 'Ping' }]
    });
  });

  it('takes several services, and service names holding a semicolon', () => {
    expect(
      parseDeepLink('?svc_id=web-01;Ping,db-01;Disk;C:,broken,;nohost').services
    ).toEqual([
      { hostName: 'web-01', serviceName: 'Ping' },
      { hostName: 'db-01', serviceName: 'Disk;C:' }
    ]);
  });

  it('takes the short form, once per service', () => {
    expect(
      parseDeepLink('?host=web-01&service=Ping&svc_id=web-01;Ping').services
    ).toEqual([{ hostName: 'web-01', serviceName: 'Ping' }]);
  });

  it('takes ISO 8601 dates, and no range that ends before it starts', () => {
    expect(
      parseDeepLink('?start=2026-12-10T08:00:00Z&end=2026-12-10T10:00:00Z')
        .period
    ).toEqual({
      end: new Date('2026-12-10T10:00:00Z'),
      start: new Date('2026-12-10T08:00:00Z')
    });
    expect(parseDeepLink('?start=200&end=100').period).toBeNull();
    expect(parseDeepLink('?start=abc&end=100').period).toBeNull();
    expect(parseDeepLink('').period).toBeNull();
  });
});

describe('getPerformanceGraphsUrl', () => {
  it('names the service and the range as the legacy page did', () => {
    const url = getPerformanceGraphsUrl({
      end: new Date(1796986632 * 1000),
      hostName: 'central-localhost',
      serviceName: 'Ping',
      start: new Date(1796900232 * 1000)
    });

    expect(url).toBe(
      '/monitoring/performances/graphs?end=1796986632&start=1796900232&svc_id=central-localhost%3BPing'
    );
    expect(parseDeepLink(url.slice(url.indexOf('?')))).toEqual(
      parseDeepLink(
        '?end=1796986632&start=1796900232&svc_id=central-localhost%3BPing'
      )
    );
  });
});
