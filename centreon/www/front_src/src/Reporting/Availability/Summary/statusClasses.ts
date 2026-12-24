import type { AvailabilityStatus } from '../models';

// How each status is painted: a class for a block, and one for a line. The
// undetermined time, when nothing is known, is hatched rather than coloured,
// so that it never reads as a status.
interface StatusClasses {
  background: string;
  stroke: string;
}

const available: StatusClasses = {
  background: 'bg-success-main',
  stroke: 'stroke-success-main'
};

const failing: StatusClasses = {
  background: 'bg-error-main',
  stroke: 'stroke-error-main'
};

const unknown: StatusClasses = {
  background: 'bg-text-disabled',
  stroke: 'stroke-text-disabled'
};

export const statusClasses: Record<AvailabilityStatus, StatusClasses> = {
  critical: failing,
  down: failing,
  downtime: {
    background: 'bg-action-in-downtime',
    stroke: 'stroke-action-in-downtime'
  },
  ok: available,
  undetermined: {
    background:
      'bg-[repeating-linear-gradient(-45deg,var(--color-divider)_0_2px,transparent_2px_5px)]',
    stroke: 'stroke-divider'
  },
  unknown,
  unreachable: unknown,
  up: available,
  warning: {
    background: 'bg-warning-main',
    stroke: 'stroke-warning-main'
  }
};
