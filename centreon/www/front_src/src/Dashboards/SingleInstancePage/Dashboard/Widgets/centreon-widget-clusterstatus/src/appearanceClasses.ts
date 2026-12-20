import type { ClusterState, HostStatus, Intensity, Severity } from './models';

// By hue and intensity, written out in full for Tailwind to find the classes.
const fills: Record<Severity, Record<Intensity, string>> = {
  critical: {
    1: 'bg-status-background-error/40',
    2: 'bg-status-background-error/60',
    3: 'bg-status-background-error/80',
    4: 'bg-status-background-error'
  },
  ok: {
    1: 'bg-status-background-success/40',
    2: 'bg-status-background-success/60',
    3: 'bg-status-background-success/80',
    4: 'bg-status-background-success'
  },
  pending: {
    1: 'bg-status-background-pending/40',
    2: 'bg-status-background-pending/60',
    3: 'bg-status-background-pending/80',
    4: 'bg-status-background-pending'
  },
  // The theme spells this token "stauts".
  unknown: {
    1: 'bg-stauts-background-unknown/40',
    2: 'bg-stauts-background-unknown/60',
    3: 'bg-stauts-background-unknown/80',
    4: 'bg-stauts-background-unknown'
  },
  warning: {
    1: 'bg-status-background-warning/40',
    2: 'bg-status-background-warning/60',
    3: 'bg-status-background-warning/80',
    4: 'bg-status-background-warning'
  }
};

// A border in the full hue, so that a light square still stands out from the
// widget background; the unknown grey would not, it takes the active grey.
const borders: Record<Severity, string> = {
  critical: 'border-status-background-error',
  ok: 'border-status-background-success',
  pending: 'border-status-background-pending',
  unknown: 'border-action-active',
  warning: 'border-status-background-warning'
};

// A host on a stopped poller takes the disabled look, dashed: its colour is
// only the last one known.
export const getSquareClasses = ({
  intensity,
  isStale,
  severity
}: {
  intensity: Intensity;
  isStale: boolean;
  severity: Severity;
}): string =>
  isStale
    ? 'border-dashed border-action-disabled bg-action-disabled-background'
    : `border-solid ${fills[severity][intensity]} ${borders[severity]}`;

// The marker of a host on a stopped poller, on its square and in the legends.
export const staleMarkerClasses =
  'size-2 rounded-full border-2 border-action-active border-solid bg-background-paper';

export const clusterStateDotClasses: Record<ClusterState, string> = {
  critical: 'bg-status-background-error',
  degraded: 'bg-status-background-warning',
  empty: 'bg-action-disabled',
  healthy: 'bg-status-background-success',
  notChecked: 'bg-status-background-pending'
};

// 20 px rather than 24 px once there are many hosts, to keep more in view.
export const getSquareSize = (hostCount: number): string =>
  hostCount > 300 ? 'size-5' : 'size-6';

// A plain dot of each hue, for the legends and lists of the tooltip.
export const severityDotClasses: Record<Severity, string> = {
  critical: 'bg-status-background-error',
  ok: 'bg-status-background-success',
  pending: 'bg-status-background-pending',
  unknown: 'bg-stauts-background-unknown',
  warning: 'bg-status-background-warning'
};

export const hostStatusDotClasses: Record<HostStatus, string> = {
  down: 'bg-status-background-error',
  pending: 'bg-status-background-pending',
  unreachable: 'bg-stauts-background-unknown',
  up: 'bg-status-background-success'
};
