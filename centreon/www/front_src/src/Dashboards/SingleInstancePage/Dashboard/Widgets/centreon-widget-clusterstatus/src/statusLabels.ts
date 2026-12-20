import type { ClusterState, HostStatus, Severity } from './models';
import {
  labelCritical,
  labelDegraded,
  labelDown,
  labelHealthy,
  labelNoHost,
  labelNotCheckedYet,
  labelOk,
  labelPending,
  labelUnknown,
  labelUnreachable,
  labelUp,
  labelWarning
} from './translatedLabels';

export const severityLabels: Record<Severity, string> = {
  critical: labelCritical,
  ok: labelOk,
  pending: labelPending,
  unknown: labelUnknown,
  warning: labelWarning
};

export const hostStatusLabels: Record<HostStatus, string> = {
  down: labelDown,
  pending: labelPending,
  unreachable: labelUnreachable,
  up: labelUp
};

export const clusterStateLabels: Record<ClusterState, string> = {
  critical: labelCritical,
  degraded: labelDegraded,
  empty: labelNoHost,
  healthy: labelHealthy,
  notChecked: labelNotCheckedYet
};
