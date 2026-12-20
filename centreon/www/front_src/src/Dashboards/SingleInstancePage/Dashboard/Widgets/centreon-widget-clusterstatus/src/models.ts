import type {
  CommonWidgetProps,
  DataWithoutMetrics,
  GlobalRefreshInterval
} from '../../models';

export type HostStatus = 'up' | 'down' | 'unreachable' | 'pending';

export type ProblemStatus = 'warning' | 'critical' | 'unknown';

export interface ProblemCount {
  handled: number;
  unhandled: number;
}

export interface ServiceCounts {
  critical: ProblemCount;
  ok: number;
  pending: number;
  total: number;
  unknown: ProblemCount;
  warning: ProblemCount;
}

export interface ServiceProblem {
  isAcknowledged: boolean;
  isInDowntime: boolean;
  name: string;
  status: ProblemStatus;
}

export interface HostHealth {
  affectedServices: number;
  color: Severity;
  id: number;
  isAcknowledged: boolean;
  isHostDown: boolean;
  isInDowntime: boolean;
  // False when its poller is stopped or silent: its statuses may be out of date.
  isPollerRunning: boolean;
  name: string;
  // The first services in problem, the most severe first; the counts cover
  // them all.
  problems: Array<ServiceProblem>;
  services: ServiceCounts;
  status: HostStatus;
}

export interface HostGroupHealth {
  hostCounts: Record<Severity, number>;
  hosts: Array<HostHealth>;
  // Over every visible host, the hosts the limit left out included.
  hostsOnStoppedPoller: number;
  id: number;
  name: string;
  totalHosts: number;
}

// The colour of a host, as the API sends it.
export type Severity = 'critical' | 'warning' | 'unknown' | 'pending' | 'ok';

// How strong the hue is, from 1 to 4: 4 is half or more of the services in
// problem, the host itself down, or no problem.
export type Intensity = 1 | 2 | 3 | 4;

export interface HostAppearance {
  // The host counts when down or unreachable and handled; a service, when its
  // problem is handled.
  hasHandledProblem: boolean;
  intensity: Intensity;
  // Its poller is not running: the colour is the last one known.
  isStale: boolean;
  severity: Severity;
}

export type ClusterState =
  | 'healthy'
  | 'degraded'
  | 'critical'
  | 'empty'
  | 'notChecked';

export interface ClusterSummary {
  counts: Record<Severity, number>;
  hostsOnStoppedPoller: number;
  notShown: number;
  state: ClusterState;
  total: number;
}

export type SortBy = 'severity' | 'name';

export interface PanelOptions {
  criticalThreshold?: number;
  degradedThreshold?: number;
  globalRefreshInterval?: GlobalRefreshInterval;
  ignoreHandledProblems?: boolean;
  refreshInterval: 'default' | 'custom' | 'manual';
  refreshIntervalCustom?: number;
  sortBy?: SortBy;
}

export interface WidgetProps extends CommonWidgetProps<PanelOptions> {
  panelData: DataWithoutMetrics;
  panelOptions: PanelOptions;
}
