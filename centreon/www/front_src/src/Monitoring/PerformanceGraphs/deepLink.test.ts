import {
  buildHostGraphsUrl,
  getPerformanceGraphsUrl,
  isSameName,
  parseDeepLink,
  parseHostGraphsLink,
  toResourceFilter
} from './deepLink';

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

  it('takes a service on each host named', () => {
    expect(
      parseDeepLink('?host=web-01&host=web-02&service=Ping').resources
    ).toEqual([
      { hostName: 'web-01', serviceName: 'Ping' },
      { hostName: 'web-02', serviceName: 'Ping' }
    ]);
  });

  it('takes at most 50 hosts and services', () => {
    const hosts = Array.from({ length: 60 }, (_, index) => `host-${index}`);

    expect(parseDeepLink(`?svc_id=${hosts.join(',')}`).resources).toHaveLength(
      50
    );
  });

  it('names each resource once', () => {
    expect(
      parseDeepLink('?host=web-01&service=Ping&svc_id=web-01;Ping').resources
    ).toEqual([{ hostName: 'web-01', serviceName: 'Ping' }]);
  });

  it('takes no range that ends before it starts, or that is not a date', () => {
    expect(parseDeepLink('?start=200&end=100').period).toBeNull();
    // longer than the 400 days the API draws, or before 1970
    expect(
      parseDeepLink('?start=2025-01-01T00:00:00Z&end=2026-12-01T00:00:00Z')
        .period
    ).toBeNull();
    expect(
      parseDeepLink('?start=1969-12-01T00:00:00Z&end=1970-01-02T00:00:00Z')
        .period
    ).toBeNull();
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

describe('toResourceFilter', () => {
  it('names a host, or a service of a host, as the API filters on it', () => {
    expect(toResourceFilter({ hostName: 'web-01' })).toBe('web-01');
    expect(
      toResourceFilter({ hostName: 'db-01', serviceName: 'Disk;C:' })
    ).toBe('db-01;Disk;C:');
  });
});

describe('parseHostGraphsLink', () => {
  it('takes a host by its id or by its name', () => {
    expect(parseHostGraphsLink('?host_id=12').host).toEqual({ id: 12 });
    expect(parseHostGraphsLink('?host=central').host).toEqual({
      name: 'central'
    });
  });

  it('takes a name made of digits as a name, never as an id', () => {
    expect(parseHostGraphsLink('?host=1234').host).toEqual({ name: '1234' });
  });

  it('takes the id over a name, and no host for an id that is not one', () => {
    expect(parseHostGraphsLink('?host=central&host_id=12').host).toEqual({
      id: 12
    });
    // rather than the graphs of another host than the link meant
    expect(parseHostGraphsLink('?host=central&host_id=12a').host).toBeNull();
    expect(parseHostGraphsLink('?host=central&host_id=').host).toBeNull();
    expect(parseHostGraphsLink('?host_id=0').host).toBeNull();
    expect(parseHostGraphsLink('?host_id=-3').host).toBeNull();
    expect(parseHostGraphsLink('?host=').host).toBeNull();
    // the API would read it as a host and one of its services
    expect(parseHostGraphsLink('?host=central;Ping').host).toBeNull();
    expect(parseHostGraphsLink('').host).toBeNull();
  });

  it('takes a relative period it knows, and a range it can draw', () => {
    expect(parseHostGraphsLink('?host_id=1&period=last_7_days').periodId).toBe(
      'last_7_days'
    );
    expect(
      parseHostGraphsLink('?host_id=1&period=last_decade').periodId
    ).toBeNull();
    expect(
      parseHostGraphsLink(
        '?host_id=1&start=2026-12-10T08:00:00.000Z&end=2026-12-10T10:00:00.000Z'
      ).range
    ).toEqual({
      end: new Date('2026-12-10T10:00:00.000Z'),
      start: new Date('2026-12-10T08:00:00.000Z')
    });
    expect(
      parseHostGraphsLink(
        '?host_id=1&start=2026-12-10T10:00:00.000Z&end=2026-12-10T08:00:00.000Z'
      ).range
    ).toBeNull();
  });

  it('tells when the period of the link cannot be drawn', () => {
    expect(parseHostGraphsLink('?host_id=1&period=').isPeriodIgnored).toBe(
      true
    );
    expect(
      parseHostGraphsLink('?host_id=1&start=garbage&end=garbage')
        .isPeriodIgnored
    ).toBe(true);
    expect(
      parseHostGraphsLink('?host_id=1&period=last_7_days').isPeriodIgnored
    ).toBe(false);
    expect(parseHostGraphsLink('?host_id=1').isPeriodIgnored).toBe(false);
    expect(
      parseHostGraphsLink('?host_id=1&period=last_decade').isPeriodIgnored
    ).toBe(true);
    expect(
      parseHostGraphsLink('?host_id=1&start=2026-12-10T08:00:00.000Z')
        .isPeriodIgnored
    ).toBe(true);
    expect(
      parseHostGraphsLink(
        '?host_id=1&period=last_decade&start=2026-12-10T08:00:00.000Z&end=2026-12-10T10:00:00.000Z'
      ).isPeriodIgnored
    ).toBe(false);
  });

  it('does not warn when a valid period of the link is used, whatever else is invalid', () => {
    const link = parseHostGraphsLink(
      '?host_id=1&period=last_7_days&start=garbage'
    );

    expect(link.isPeriodIgnored).toBe(false);
    expect(link.periodId).toBe('last_7_days');
    expect(link.range).toBeNull();
    expect(
      parseHostGraphsLink(
        '?host_id=1&period=last_7_days&start=2026-12-10T10:00:00.000Z&end=2026-12-10T08:00:00.000Z'
      ).isPeriodIgnored
    ).toBe(false);
  });

  it('takes the service whose trends to open', () => {
    expect(parseHostGraphsLink('?host_id=1&service=Ping').serviceName).toBe(
      'Ping'
    );
    expect(parseHostGraphsLink('?host_id=1&service=').serviceName).toBeNull();
  });
});

describe('buildHostGraphsUrl', () => {
  it('names the host by id or by name, under the page route', () => {
    expect(buildHostGraphsUrl({ host: { id: 12 } })).toBe(
      '/monitoring/performances/graphs/host?host_id=12'
    );
    expect(buildHostGraphsUrl({ host: { name: 'web 01' } })).toBe(
      '/monitoring/performances/graphs/host?host=web+01'
    );
  });

  it('keeps a relative period by its id and a range by its dates', () => {
    expect(
      buildHostGraphsUrl({
        host: { id: 12 },
        period: {
          end: '2026-12-10T10:00:00.000Z',
          id: 'last_24_h',
          start: '2026-12-09T10:00:00.000Z'
        }
      })
    ).toBe('/monitoring/performances/graphs/host?host_id=12&period=last_24_h');

    const url = buildHostGraphsUrl({
      host: { name: 'central' },
      period: {
        end: '2026-12-10T10:00:00.000Z',
        id: null,
        start: '2026-12-10T08:00:00.000Z'
      },
      serviceName: 'Disk;C:'
    });
    expect(parseHostGraphsLink(url.slice(url.indexOf('?')))).toEqual({
      host: { name: 'central' },
      isPeriodIgnored: false,
      periodId: null,
      range: {
        end: new Date('2026-12-10T10:00:00.000Z'),
        start: new Date('2026-12-10T08:00:00.000Z')
      },
      serviceName: 'Disk;C:'
    });
  });
});

describe('isSameName', () => {
  it('compares names as the database does', () => {
    expect(isSameName('Ping ', 'ping')).toBe(true);
    expect(isSameName('Mémoire', 'memoire')).toBe(true);
    expect(isSameName('Ping', 'Pong')).toBe(false);
  });
});
