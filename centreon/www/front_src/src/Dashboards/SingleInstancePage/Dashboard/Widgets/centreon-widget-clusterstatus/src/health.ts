import { clamp, sort } from 'ramda';

import type {
  ClusterState,
  ClusterSummary,
  HandledLook,
  HostAppearance,
  HostGroupHealth,
  HostHealth,
  Intensity,
  Severity,
  SortBy
} from './models';

// Minimum share of a host's services counted in its colour for each
// intensity, strongest first.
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

// A host down and handled whose colour is ok: the API left it out. Downtime
// first, as Resources Status does.
const getHandledLook = (host: HostHealth): HandledLook | null => {
  if (host.color !== 'ok' || !isHostProblem(host) || !isHandled(host)) {
    return null;
  }

  return host.isInDowntime ? 'downtime' : 'acknowledged';
};

// Colour from the API; intensity from the share of services counted in the
// colour, full for a host down, ok or pending.
export const getHostAppearance = (host: HostHealth): HostAppearance => {
  const { color, isHostDown, services } = host;

  return {
    handledLook: getHandledLook(host),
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

// By name, or most severe first: the severity order mirrors the API ranking
// (DbalHostGroupHealthRepository), keep them in step; ties fall back to a
// natural name order.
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

// The options form cannot validate one field against another, so the widget
// warns about inverted thresholds itself.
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
