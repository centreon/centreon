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
  id: number;
  isAcknowledged: boolean;
  isInDowntime: boolean;
  name: string;
  // The first services in problem, the most severe first; the counts cover
  // them all.
  problems: Array<ServiceProblem>;
  services: ServiceCounts;
  status: HostStatus;
}

export interface HostGroupHealth {
  // The hosts listed, the most severe first, up to the host limit.
  hosts: Array<HostHealth>;
  id: number;
  name: string;
  // The hosts of the group the user may see, listed or not.
  totalHosts: number;
}

// The hue of a square, from the worst problem that counts.
export type Severity = 'critical' | 'warning' | 'unknown' | 'pending' | 'ok';

// How strong the hue is, from 1 (few services affected) to 4 (most of them,
// or the host itself).
export type Intensity = 1 | 2 | 3 | 4;

export interface HostAppearance {
  // The services whose problem counts in the colour.
  affectedServices: number;
  // A problem acknowledged or in downtime exists on the host or its services.
  hasHandledProblem: boolean;
  intensity: Intensity;
  // The host itself is down or unreachable, and the problem counts.
  isHostDown: boolean;
  severity: Severity;
}

export type ClusterState = 'healthy' | 'degraded' | 'critical' | 'empty';

export interface ClusterSummary {
  counts: Record<Severity, number>;
  // The visible hosts the host limit left out.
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
