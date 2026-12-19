import {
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
  id: 1,
  isAcknowledged: false,
  isInDowntime: false,
  name: 'web-01',
  problems: [],
  services: buildServices({ ok: 10 }),
  status: 'up',
  ...host
});

const appearance = (
  host: Partial<HostHealth>,
  ignoreHandledProblems = true
): ReturnType<typeof getHostAppearance> =>
  getHostAppearance({ host: buildHost(host), ignoreHandledProblems });

describe('getHostAppearance', () => {
  describe('a host down or unreachable', () => {
    it.each(['down', 'unreachable'] as const)(
      'is critical at full intensity when %s, whatever its services',
      (status) => {
        expect(
          appearance({ services: buildServices({ ok: 40 }), status })
        ).toEqual({
          affectedServices: 0,
          hasHandledProblem: false,
          intensity: 4,
          isHostDown: true,
          severity: 'critical'
        });
      }
    );

    it('is not critical when acknowledged and handled problems are ignored, but is marked', () => {
      expect(
        appearance({ isAcknowledged: true, status: 'down' })
      ).toMatchObject({
        hasHandledProblem: true,
        isHostDown: false,
        severity: 'ok'
      });
    });

    it('takes its unhandled services when in downtime and handled problems are ignored', () => {
      expect(
        appearance({
          isInDowntime: true,
          services: buildServices({
            ok: 1,
            warning: { handled: 0, unhandled: 3 }
          }),
          status: 'unreachable'
        })
      ).toMatchObject({ hasHandledProblem: true, severity: 'warning' });
    });

    it('stays critical when acknowledged and handled problems count, and is marked', () => {
      expect(
        appearance({ isAcknowledged: true, status: 'down' }, false)
      ).toMatchObject({
        hasHandledProblem: true,
        intensity: 4,
        isHostDown: true,
        severity: 'critical'
      });
    });
  });

  describe('a host up', () => {
    it('is ok without service problem', () => {
      expect(appearance({})).toEqual({
        affectedServices: 0,
        hasHandledProblem: false,
        intensity: 4,
        isHostDown: false,
        severity: 'ok'
      });
    });

    it('is ok without any service', () => {
      expect(appearance({ services: buildServices() })).toMatchObject({
        severity: 'ok'
      });
    });

    it('ignores pending services', () => {
      expect(
        appearance({ services: buildServices({ ok: 1, pending: 5 }) })
      ).toMatchObject({ severity: 'ok' });
    });

    it.each([
      [
        'critical before warning and unknown',
        {
          critical: { handled: 0, unhandled: 1 },
          unknown: { handled: 0, unhandled: 1 },
          warning: { handled: 0, unhandled: 1 }
        },
        'critical'
      ],
      [
        'warning before unknown',
        {
          unknown: { handled: 0, unhandled: 2 },
          warning: { handled: 0, unhandled: 1 }
        },
        'warning'
      ],
      [
        'unknown before ok',
        { unknown: { handled: 0, unhandled: 1 } },
        'unknown'
      ]
    ])('takes the colour of its worst service: %s', (_, counts, severity) => {
      expect(
        appearance({ services: buildServices({ ok: 20, ...counts }) })
      ).toMatchObject({ severity });
    });

    it('counts every service in problem, not only the worst ones, in the intensity', () => {
      expect(
        appearance({
          services: buildServices({
            critical: { handled: 0, unhandled: 1 },
            ok: 4,
            warning: { handled: 0, unhandled: 5 }
          })
        })
      ).toEqual({
        affectedServices: 6,
        hasHandledProblem: false,
        intensity: 4,
        isHostDown: false,
        severity: 'critical'
      });
    });

    it.each([
      [1, 40, 1],
      [4, 40, 2],
      [10, 40, 3],
      [20, 40, 4],
      [30, 40, 4]
    ] as const)(
      'with %i critical services out of %i, has intensity %i',
      (criticals, total, intensity) => {
        expect(
          appearance({
            services: buildServices({
              critical: { handled: 0, unhandled: criticals },
              ok: total - criticals
            })
          })
        ).toMatchObject({ intensity, severity: 'critical' });
      }
    );

    describe('with problems acknowledged or in downtime', () => {
      const services = buildServices({
        critical: { handled: 2, unhandled: 0 },
        ok: 6,
        warning: { handled: 0, unhandled: 2 }
      });

      it('leaves them out of the colour and the intensity when they are ignored, and is marked', () => {
        expect(appearance({ services })).toEqual({
          affectedServices: 2,
          hasHandledProblem: true,
          intensity: 2,
          isHostDown: false,
          severity: 'warning'
        });
      });

      it('counts them like the others when they are not ignored, and is still marked', () => {
        expect(appearance({ services }, false)).toEqual({
          affectedServices: 4,
          hasHandledProblem: true,
          intensity: 3,
          isHostDown: false,
          severity: 'critical'
        });
      });

      it('is ok and marked when every problem is handled and ignored', () => {
        expect(
          appearance({
            services: buildServices({
              ok: 3,
              unknown: { handled: 1, unhandled: 0 }
            })
          })
        ).toMatchObject({ hasHandledProblem: true, severity: 'ok' });
      });
    });
  });

  describe('a host pending', () => {
    it('is pending without service problem', () => {
      expect(
        appearance({ services: buildServices(), status: 'pending' })
      ).toEqual({
        affectedServices: 0,
        hasHandledProblem: false,
        intensity: 4,
        isHostDown: false,
        severity: 'pending'
      });
    });

    it('takes the colour of its worst service when one is in problem', () => {
      expect(
        appearance({
          services: buildServices({
            ok: 1,
            warning: { handled: 0, unhandled: 1 }
          }),
          status: 'pending'
        })
      ).toMatchObject({ intensity: 4, severity: 'warning' });
    });

    it('stays pending when its only problem is handled and ignored', () => {
      expect(
        appearance({
          services: buildServices({ critical: { handled: 1, unhandled: 0 } }),
          status: 'pending'
        })
      ).toMatchObject({ hasHandledProblem: true, severity: 'pending' });
    });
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
  const hosts = [
    buildHost({ id: 1, name: 'web-10' }),
    buildHost({
      id: 2,
      name: 'web-2',
      services: buildServices({
        ok: 39,
        warning: { handled: 0, unhandled: 1 }
      })
    }),
    buildHost({ id: 3, name: 'db-1', status: 'down' }),
    buildHost({
      id: 4,
      name: 'web-3',
      services: buildServices({
        ok: 1,
        warning: { handled: 0, unhandled: 3 }
      })
    }),
    buildHost({
      id: 5,
      name: 'app-1',
      services: buildServices(),
      status: 'pending'
    }),
    buildHost({
      id: 6,
      name: 'web-1',
      services: buildServices({ critical: { handled: 1, unhandled: 0 }, ok: 1 })
    })
  ];

  const names = (sorted: Array<HostHealth>): Array<string> =>
    sorted.map(({ name }) => name);

  it('puts the most severe first, then the most intense, then by name', () => {
    expect(
      names(
        sortHosts({ hosts, ignoreHandledProblems: true, sortBy: 'severity' })
      )
    ).toEqual(['db-1', 'web-3', 'web-2', 'app-1', 'web-1', 'web-10']);
  });

  it('weighs handled problems when they count', () => {
    expect(
      names(
        sortHosts({ hosts, ignoreHandledProblems: false, sortBy: 'severity' })
      )
    ).toEqual(['db-1', 'web-1', 'web-3', 'web-2', 'app-1', 'web-10']);
  });

  it('sorts by name, numbers in their natural order', () => {
    expect(
      names(sortHosts({ hosts, ignoreHandledProblems: true, sortBy: 'name' }))
    ).toEqual(['app-1', 'db-1', 'web-1', 'web-2', 'web-3', 'web-10']);
  });

  it('does not change the given list', () => {
    sortHosts({ hosts, ignoreHandledProblems: true, sortBy: 'name' });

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
});

describe('getClusterSummary', () => {
  const hosts = [
    buildHost({ id: 1, status: 'down' }),
    buildHost({
      id: 2,
      services: buildServices({
        critical: { handled: 1, unhandled: 0 },
        ok: 3
      })
    }),
    buildHost({
      id: 3,
      services: buildServices({
        ok: 3,
        warning: { handled: 0, unhandled: 1 }
      })
    }),
    buildHost({ id: 4, services: buildServices(), status: 'pending' }),
    buildHost({ id: 5 })
  ];

  it('counts the hosts by colour and those the limit left out', () => {
    expect(
      getClusterSummary({ hosts, ignoreHandledProblems: true, totalHosts: 8 })
    ).toEqual({
      counts: { critical: 1, ok: 2, pending: 1, unknown: 0, warning: 1 },
      notShown: 3,
      // 2 hosts in problem out of 8: 25 %, above the 20 % of the default
      state: 'degraded',
      total: 8
    });
  });

  it('follows the handled problems option', () => {
    expect(
      getClusterSummary({ hosts, ignoreHandledProblems: false, totalHosts: 5 })
    ).toMatchObject({
      counts: { critical: 2, ok: 1, pending: 1, unknown: 0, warning: 1 },
      state: 'critical'
    });
  });

  it('passes the thresholds on to the cluster state', () => {
    expect(
      getClusterSummary({
        criticalThreshold: 90,
        degradedThreshold: 30,
        hosts,
        ignoreHandledProblems: true,
        totalHosts: 5
      }).state
    ).toBe('degraded');
  });
});
