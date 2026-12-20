import { clamp, sort } from 'ramda';

import type {
  ClusterState,
  ClusterSummary,
  HostAppearance,
  HostGroupHealth,
  HostHealth,
  Intensity,
  Severity,
  SortBy
} from './models';

// The share of a host's services in problem from which each intensity applies,
// the strongest first.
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

const getShare = ({ affectedServices, services }: HostHealth): number =>
  services.total === 0 ? 0 : affectedServices / services.total;

// How a host square looks: the colour comes from the API; the intensity, from
// the share of the host's services whose problem counts, is full for a host
// down, ok or pending.
export const getHostAppearance = (host: HostHealth): HostAppearance => {
  const { color, isHostDown, services } = host;

  return {
    hasHandledProblem:
      (isHostProblem(host) && isHandled(host)) ||
      [services.critical, services.warning, services.unknown].some(
        ({ handled }) => handled > 0
      ),
    intensity:
      isHostDown || color === 'ok' || color === 'pending'
        ? 4
        : getIntensity(getShare(host)),
    isStale: !host.isPollerRunning,
    severity: color
  };
};

interface SortHostsProps {
  hosts: Array<HostHealth>;
  sortBy: SortBy;
}

const compareNames = (a: HostHealth, b: HostHealth): number =>
  a.name.localeCompare(b.name, undefined, { numeric: true }) || a.id - b.id;

// By name, or the most severe first, as the API ranks them: by colour, a host
// down before a host whose services are critical, then by the share and the
// number of services in problem, then by name.
export const sortHosts = ({
  hosts,
  sortBy
}: SortHostsProps): Array<HostHealth> =>
  sort(
    sortBy === 'name'
      ? compareNames
      : (a, b) =>
          severityRanks[b.color] - severityRanks[a.color] ||
          Number(b.isHostDown) - Number(a.isHostDown) ||
          getShare(b) - getShare(a) ||
          b.affectedServices - a.affectedServices ||
          compareNames(a, b),
    hosts
  );

interface GetClusterSummaryProps {
  criticalThreshold?: number;
  degradedThreshold?: number;
  hostGroup: HostGroupHealth;
}

const toPercentage = clamp(0, 100);

// The options form cannot compare two of its fields: the widget tells it.
export const areThresholdsInverted = ({
  degradedThreshold = defaultDegradedThreshold,
  criticalThreshold = defaultCriticalThreshold
}: {
  criticalThreshold?: number;
  degradedThreshold?: number;
}): boolean =>
  toPercentage(degradedThreshold) > toPercentage(criticalThreshold);

// The state of a cluster from the share of its checked hosts in problem,
// pending hosts left out: critical strictly above the critical threshold,
// degraded strictly above the degraded one, healthy otherwise. Empty without
// host; not checked yet when every host is pending. The thresholds are
// percentages; given in the wrong order, the lower one is the degraded one.
export const getClusterState = ({
  problemHosts,
  pendingHosts = 0,
  totalHosts,
  degradedThreshold = defaultDegradedThreshold,
  criticalThreshold = defaultCriticalThreshold
}: {
  criticalThreshold?: number;
  degradedThreshold?: number;
  pendingHosts?: number;
  problemHosts: number;
  totalHosts: number;
}): ClusterState => {
  if (totalHosts === 0) {
    return 'empty';
  }

  const checkedHosts = totalHosts - pendingHosts;

  if (checkedHosts <= 0) {
    return 'notChecked';
  }

  const [degraded, critical] = sort(
    (a, b) => a - b,
    [toPercentage(degradedThreshold), toPercentage(criticalThreshold)]
  );
  const share = (problemHosts / checkedHosts) * 100;

  if (share > critical) {
    return 'critical';
  }

  return share > degraded ? 'degraded' : 'healthy';
};

// From the counts the API makes over every visible host of the group, the
// hosts the limit leaves out included.
export const getClusterSummary = ({
  hostGroup,
  degradedThreshold,
  criticalThreshold
}: GetClusterSummaryProps): ClusterSummary => {
  const counts = hostGroup.hostCounts;

  return {
    counts,
    hostsOnStoppedPoller: hostGroup.hostsOnStoppedPoller,
    notShown: Math.max(hostGroup.totalHosts - hostGroup.hosts.length, 0),
    state: getClusterState({
      criticalThreshold,
      degradedThreshold,
      pendingHosts: counts.pending,
      problemHosts: counts.critical + counts.warning + counts.unknown,
      totalHosts: hostGroup.totalHosts
    }),
    total: hostGroup.totalHosts
  };
};
