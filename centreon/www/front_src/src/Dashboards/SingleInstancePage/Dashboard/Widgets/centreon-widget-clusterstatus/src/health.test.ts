import {
  areThresholdsInverted,
  getClusterState,
  getClusterSummary,
  getHostAppearance,
  getIntensity,
  sortHosts
} from './health';
import type { HostHealth, ProblemCount, ServiceCounts } from './models';

const none: ProblemCount = { handled: 0, unhandled: 0 };

const buildServices = (counts: Partial<ServiceCounts> = {}): ServiceCounts => {
  const services = {
    critical: none,
    ok: 0,
    pending: 0,
    unknown: none,
    warning: none,
    ...counts
  };
  const problems = [services.critical, services.warning, services.unknown]
    .map(({ handled, unhandled }) => handled + unhandled)
    .reduce((a, b) => a + b, 0);

  return {
    ...services,
    total: services.ok + services.pending + problems
  };
};

const buildHost = (host: Partial<HostHealth> = {}): HostHealth => ({
  affectedServices: 0,
  color: 'ok',
  id: 1,
  isAcknowledged: false,
  isHostDown: false,
  isInDowntime: false,
  isPollerRunning: true,
  name: 'web-01',
  problems: [],
  services: buildServices({ ok: 10 }),
  status: 'up',
  ...host
});

describe('getHostAppearance', () => {
  it('takes the colour of the API', () => {
    expect(
      getHostAppearance(
        buildHost({
          affectedServices: 1,
          color: 'warning',
          services: buildServices({
            ok: 9,
            warning: { handled: 0, unhandled: 1 }
          })
        })
      ).severity
    ).toBe('warning');
  });

  it('gives the intensity from the share of the services whose problem counts', () => {
    const services = buildServices({
      critical: { handled: 0, unhandled: 3 },
      ok: 7
    });

    expect(
      getHostAppearance(
        buildHost({ affectedServices: 3, color: 'critical', services })
      ).intensity
    ).toBe(3);
  });

  it.each([
    ['a host down', { color: 'critical', isHostDown: true, status: 'down' }],
    ['an ok host', { color: 'ok' }],
    ['a pending host', { color: 'pending', status: 'pending' }]
  ] as const)('paints %s at full intensity', (_, host) => {
    expect(getHostAppearance(buildHost(host)).intensity).toBe(4);
  });

  it('marks a host down and handled', () => {
    expect(
      getHostAppearance(
        buildHost({ isAcknowledged: true, status: 'unreachable' })
      ).hasHandledProblem
    ).toBe(true);
  });

  it('does not mark a host up that is only acknowledged', () => {
    expect(
      getHostAppearance(buildHost({ isAcknowledged: true })).hasHandledProblem
    ).toBe(false);
  });

  it('tells a host on a stopped poller, keeping its colour', () => {
    const appearance = getHostAppearance(
      buildHost({ color: 'critical', isHostDown: true, isPollerRunning: false })
    );

    expect(appearance).toMatchObject({ isStale: true, severity: 'critical' });
    expect(getHostAppearance(buildHost()).isStale).toBe(false);
  });

  it.each([
    ['acknowledged', { isAcknowledged: true }],
    ['downtime', { isInDowntime: true }],
    ['downtime', { isAcknowledged: true, isInDowntime: true }]
  ] as const)(
    'shows a host down whose colour leaves it out as handled: %s',
    (look, handled) => {
      expect(
        getHostAppearance(buildHost({ ...handled, status: 'down' })).handledLook
      ).toBe(look);
    }
  );

  it.each([
    [
      'counted in its colour',
      {
        color: 'critical',
        isAcknowledged: true,
        isHostDown: true,
        status: 'down'
      }
    ],
    ['up', { isAcknowledged: true }],
    ['down and not handled', { status: 'down' }]
  ] as const)('keeps the colour of a host %s', (_, host) => {
    expect(getHostAppearance(buildHost(host)).handledLook).toBeNull();
  });

  it('marks a host whose service problem is handled', () => {
    expect(
      getHostAppearance(
        buildHost({
          services: buildServices({
            ok: 3,
            unknown: { handled: 1, unhandled: 0 }
          })
        })
      ).hasHandledProblem
    ).toBe(true);
  });
});

describe('getIntensity', () => {
  it.each([
    [0.01, 1],
    [0.0999, 1],
    [0.1, 2],
    [0.2499, 2],
    [0.25, 3],
    [0.4999, 3],
    [0.5, 4],
    [1, 4]
  ] as const)('turns a share of %f into step %i', (share, intensity) => {
    expect(getIntensity(share)).toBe(intensity);
  });
});

describe('sortHosts', () => {
  const warning = (
    id: number,
    name: string,
    affectedServices: number,
    total: number
  ): HostHealth =>
    buildHost({
      affectedServices,
      color: 'warning',
      id,
      name,
      services: buildServices({
        ok: total - affectedServices,
        warning: { handled: 0, unhandled: affectedServices }
      })
    });

  const hosts = [
    buildHost({ id: 1, name: 'web-10' }),
    warning(2, 'web-2', 1, 40),
    buildHost({ color: 'pending', id: 5, name: 'app-1', status: 'pending' }),
    buildHost({ color: 'critical', id: 3, name: 'db-1', status: 'down' })
  ];

  const names = (sorted: Array<HostHealth>): Array<string> =>
    sorted.map(({ name }) => name);

  it('puts the most severe colour first', () => {
    expect(names(sortHosts({ hosts, sortBy: 'severity' }))).toEqual([
      'db-1',
      'web-2',
      'app-1',
      'web-10'
    ]);
  });

  it('puts a host down before a host whose services are critical, whatever the names', () => {
    const criticalServices = buildHost({
      affectedServices: 10,
      color: 'critical',
      id: 6,
      name: 'a-services',
      services: buildServices({ critical: { handled: 0, unhandled: 10 } })
    });
    const down = buildHost({
      color: 'critical',
      id: 7,
      isHostDown: true,
      name: 'z-down',
      status: 'down'
    });

    expect(
      names(sortHosts({ hosts: [criticalServices, down], sortBy: 'severity' }))
    ).toEqual(['z-down', 'a-services']);
  });

  it('then puts the larger share, then the more services in problem, whatever the names', () => {
    const sorted = sortHosts({
      hosts: [
        warning(8, 'a-few', 1, 10),
        warning(9, 'b-same-share-fewer', 2, 4),
        warning(10, 'c-same-share-more', 4, 8)
      ],
      sortBy: 'severity'
    });

    expect(names(sorted)).toEqual([
      'c-same-share-more',
      'b-same-share-fewer',
      'a-few'
    ]);
  });

  it('sorts by name, numbers in their natural order', () => {
    expect(names(sortHosts({ hosts, sortBy: 'name' }))).toEqual([
      'app-1',
      'db-1',
      'web-2',
      'web-10'
    ]);
  });

  it('does not change the given list', () => {
    sortHosts({ hosts, sortBy: 'name' });

    expect(hosts[0].name).toBe('web-10');
  });
});

describe('getClusterState', () => {
  it.each([
    [0, 10, 'healthy'],
    [2, 10, 'healthy'],
    [3, 10, 'degraded'],
    [5, 10, 'degraded'],
    [6, 10, 'critical']
  ] as const)(
    'with %i hosts in problem out of %i and the default thresholds (20 %, 50 %), is %s',
    (problemHosts, totalHosts, state) => {
      expect(getClusterState({ problemHosts, totalHosts })).toBe(state);
    }
  );

  it('applies custom thresholds', () => {
    expect(
      getClusterState({
        criticalThreshold: 30,
        degradedThreshold: 5,
        problemHosts: 1,
        totalHosts: 10
      })
    ).toBe('degraded');
    expect(
      getClusterState({
        criticalThreshold: 30,
        degradedThreshold: 5,
        problemHosts: 4,
        totalHosts: 10
      })
    ).toBe('critical');
  });

  it('takes the lower threshold as the degraded one when given in the wrong order', () => {
    expect(
      getClusterState({
        criticalThreshold: 10,
        degradedThreshold: 60,
        problemHosts: 3,
        totalHosts: 10
      })
    ).toBe('degraded');
  });

  it('is empty without host', () => {
    expect(getClusterState({ problemHosts: 0, totalHosts: 0 })).toBe('empty');
  });

  it('is not checked yet when every host is pending', () => {
    expect(
      getClusterState({ pendingHosts: 4, problemHosts: 0, totalHosts: 4 })
    ).toBe('notChecked');
  });

  it('leaves the pending hosts out of the share', () => {
    // 1 host in problem out of the 2 checked: 50 %, not 10 %
    expect(
      getClusterState({ pendingHosts: 8, problemHosts: 1, totalHosts: 10 })
    ).toBe('degraded');
    expect(
      getClusterState({ pendingHosts: 8, problemHosts: 0, totalHosts: 10 })
    ).toBe('healthy');
  });

  it('compares the share strictly with the thresholds', () => {
    expect(getClusterState({ problemHosts: 2, totalHosts: 10 })).toBe(
      'healthy'
    );
    expect(getClusterState({ problemHosts: 5, totalHosts: 10 })).toBe(
      'degraded'
    );
  });
});

describe('areThresholdsInverted', () => {
  it.each([
    [{}, false],
    [{ criticalThreshold: 30, degradedThreshold: 30 }, false],
    [{ criticalThreshold: 10, degradedThreshold: 60 }, true],
    [{ degradedThreshold: 70 }, true],
    [{ criticalThreshold: 150, degradedThreshold: 120 }, false]
  ] as const)('tells %o inverted: %s', (thresholds, inverted) => {
    expect(areThresholdsInverted(thresholds)).toBe(inverted);
  });
});

describe('getClusterSummary', () => {
  const hostGroup = {
    // the counts the API makes over every visible host, listed or not
    hostCounts: { critical: 1, ok: 4, pending: 1, unknown: 0, warning: 1 },
    hosts: [buildHost({ id: 1, status: 'down' }), buildHost({ id: 2 })],
    hostsOnStoppedPoller: 2,
    id: 3,
    name: 'Linux',
    totalHosts: 7
  };

  it('takes the counts of the API, the hosts the limit left out included', () => {
    expect(getClusterSummary({ hostGroup })).toEqual({
      counts: { critical: 1, ok: 4, pending: 1, unknown: 0, warning: 1 },
      hostsOnStoppedPoller: 2,
      notShown: 5,
      // 2 hosts in problem out of the 6 checked: 33 %, above the 20 % default
      state: 'degraded',
      total: 7
    });
  });

  it('passes the thresholds on to the cluster state', () => {
    expect(
      getClusterSummary({
        criticalThreshold: 25,
        degradedThreshold: 10,
        hostGroup
      }).state
    ).toBe('critical');
  });

  it('is not checked yet when every host is pending', () => {
    expect(
      getClusterSummary({
        hostGroup: {
          ...hostGroup,
          hostCounts: { critical: 0, ok: 0, pending: 7, unknown: 0, warning: 0 }
        }
      }).state
    ).toBe('notChecked');
  });

  it('judges a mostly pending group on its few checked hosts', () => {
    expect(
      getClusterSummary({
        hostGroup: {
          ...hostGroup,
          hostCounts: { critical: 0, ok: 2, pending: 5, unknown: 0, warning: 0 }
        }
      }).state
    ).toBe('healthy');
  });

  it('is empty without host', () => {
    expect(
      getClusterSummary({
        hostGroup: {
          ...hostGroup,
          hostCounts: {
            critical: 0,
            ok: 0,
            pending: 0,
            unknown: 0,
            warning: 0
          },
          hosts: [],
          totalHosts: 0
        }
      })
    ).toMatchObject({ notShown: 0, state: 'empty', total: 0 });
  });
});
