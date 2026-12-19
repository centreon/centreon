import { clamp, sort } from 'ramda';

import type {
  ClusterState,
  ClusterSummary,
  HostAppearance,
  HostHealth,
  Intensity,
  ProblemCount,
  Severity,
  SortBy
} from './models';

// The share of a host's services in problem from which each intensity applies,
// the strongest first: 50 % or more is step 4, 25 % step 3, 10 % step 2,
// anything less step 1.
export const intensitySteps: Array<{ from: number; intensity: Intensity }> = [
  { from: 0.5, intensity: 4 },
  { from: 0.25, intensity: 3 },
  { from: 0.1, intensity: 2 }
];

export const defaultDegradedThreshold = 20;
export const defaultCriticalThreshold = 50;

const severityRanks: Record<Severity, number> = {
  critical: 4,
  ok: 0,
  pending: 1,
  unknown: 2,
  warning: 3
};

const problemSeverities: Array<Severity> = ['critical', 'warning', 'unknown'];

export const isProblemSeverity = (severity: Severity): boolean =>
  problemSeverities.includes(severity);

const isHandled = ({
  isAcknowledged,
  isInDowntime
}: {
  isAcknowledged: boolean;
  isInDowntime: boolean;
}): boolean => isAcknowledged || isInDowntime;

const isHostProblem = (host: HostHealth): boolean =>
  host.status === 'down' || host.status === 'unreachable';

export const getIntensity = (share: number): Intensity =>
  intensitySteps.find(({ from }) => share >= from)?.intensity ?? 1;

interface GetHostAppearanceProps {
  host: HostHealth;
  // Problems acknowledged or in downtime do not count in the colour.
  ignoreHandledProblems: boolean;
}

// The colour of a host square:
// 1. a host down or unreachable is critical, at full intensity, whatever its
//    services;
// 2. otherwise its worst service problem gives the hue, critical before
//    warning before unknown, and the share of its services in problem the
//    intensity;
// 3. a pending host without service problem is pending;
// 4. with `ignoreHandledProblems`, a problem acknowledged or in downtime, of
//    the host or of a service, does not count; the square is still marked.
export const getHostAppearance = ({
  host,
  ignoreHandledProblems
}: GetHostAppearanceProps): HostAppearance => {
  const { critical, warning, unknown, total } = host.services;
  const count = ({ handled, unhandled }: ProblemCount): number =>
    ignoreHandledProblems ? unhandled : unhandled + handled;

  const hasHandledProblem =
    (isHostProblem(host) && isHandled(host)) ||
    [critical, warning, unknown].some(({ handled }) => handled > 0);

  const affectedServices = count(critical) + count(warning) + count(unknown);

  if (isHostProblem(host) && !(ignoreHandledProblems && isHandled(host))) {
    return {
      affectedServices,
      hasHandledProblem,
      intensity: 4,
      isHostDown: true,
      severity: 'critical'
    };
  }

  if (affectedServices === 0) {
    return {
      affectedServices,
      hasHandledProblem,
      intensity: 4,
      isHostDown: false,
      severity: host.status === 'pending' ? 'pending' : 'ok'
    };
  }

  const worst: Severity =
    count(critical) > 0
      ? 'critical'
      : count(warning) > 0
        ? 'warning'
        : 'unknown';

  return {
    affectedServices,
    hasHandledProblem,
    intensity: getIntensity(affectedServices / total),
    isHostDown: false,
    severity: worst
  };
};

interface SortHostsProps {
  hosts: Array<HostHealth>;
  ignoreHandledProblems: boolean;
  sortBy: SortBy;
}

const compareNames = (a: HostHealth, b: HostHealth): number =>
  a.name.localeCompare(b.name, undefined, { numeric: true }) || a.id - b.id;

// By name, or the most severe first: by hue, a host down or unreachable before
// a host whose services are critical, then by intensity, then by the number of
// services in problem, then by name.
export const sortHosts = ({
  hosts,
  ignoreHandledProblems,
  sortBy
}: SortHostsProps): Array<HostHealth> => {
  if (sortBy === 'name') {
    return sort(compareNames, hosts);
  }

  const appearances = new Map(
    hosts.map((host) => [
      host,
      getHostAppearance({ host, ignoreHandledProblems })
    ])
  );

  return sort((a, b) => {
    const first = appearances.get(a) as HostAppearance;
    const second = appearances.get(b) as HostAppearance;

    return (
      severityRanks[second.severity] - severityRanks[first.severity] ||
      Number(second.isHostDown) - Number(first.isHostDown) ||
      second.intensity - first.intensity ||
      second.affectedServices - first.affectedServices ||
      compareNames(a, b)
    );
  }, hosts);
};

interface GetClusterSummaryProps {
  criticalThreshold?: number;
  degradedThreshold?: number;
  hosts: Array<HostHealth>;
  ignoreHandledProblems: boolean;
  totalHosts: number;
}

const toPercentage = clamp(0, 100);

// The state of a cluster from the share of its hosts in problem: critical
// above the critical threshold, degraded above the degraded one, healthy
// otherwise. The thresholds are percentages; given in the wrong order, the
// lower one is the degraded threshold. The hosts the limit left out are the
// healthiest, and count as not in problem.
export const getClusterState = ({
  problemHosts,
  totalHosts,
  degradedThreshold = defaultDegradedThreshold,
  criticalThreshold = defaultCriticalThreshold
}: {
  criticalThreshold?: number;
  degradedThreshold?: number;
  problemHosts: number;
  totalHosts: number;
}): ClusterState => {
  if (totalHosts === 0) {
    return 'empty';
  }

  const [degraded, critical] = sort(
    (a, b) => a - b,
    [toPercentage(degradedThreshold), toPercentage(criticalThreshold)]
  );
  const share = (problemHosts / totalHosts) * 100;

  if (share > critical) {
    return 'critical';
  }

  return share > degraded ? 'degraded' : 'healthy';
};

export const getClusterSummary = ({
  hosts,
  totalHosts,
  ignoreHandledProblems,
  degradedThreshold,
  criticalThreshold
}: GetClusterSummaryProps): ClusterSummary => {
  const counts: Record<Severity, number> = {
    critical: 0,
    ok: 0,
    pending: 0,
    unknown: 0,
    warning: 0
  };

  hosts.forEach((host) => {
    counts[getHostAppearance({ host, ignoreHandledProblems }).severity] += 1;
  });

  const problemHosts = counts.critical + counts.warning + counts.unknown;

  return {
    counts,
    notShown: Math.max(totalHosts - hosts.length, 0),
    state: getClusterState({
      criticalThreshold,
      degradedThreshold,
      problemHosts,
      totalHosts
    }),
    total: totalHosts
  };
};
