import type { ClusterState, HostStatus, Intensity, Severity } from './models';

// The fill of a square by hue and intensity: the status colour of the theme,
// at 40 %, 60 %, 80 % and 100 % opacity, so that both themes keep it. Written
// out in full for Tailwind to find the classes.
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

export const getSquareClasses = ({
  intensity,
  severity
}: {
  intensity: Intensity;
  severity: Severity;
}): string => `${fills[severity][intensity]} ${borders[severity]}`;

export const clusterStateDotClasses: Record<ClusterState, string> = {
  critical: 'bg-status-background-error',
  degraded: 'bg-status-background-warning',
  empty: 'bg-action-disabled',
  healthy: 'bg-status-background-success'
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
