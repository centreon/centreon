import type { Health } from '../health';

// How a link is drawn, on the map and in its legend.
export const strokes: Record<Health, string> = {
  down: 'stroke-error-main',
  established: 'stroke-success-main',
  unknown: 'stroke-text-disabled',
  waiting: 'stroke-warning-main'
};

export const dashes: Record<Health, string | undefined> = {
  down: '6 5',
  established: undefined,
  unknown: '6 5',
  waiting: '6 5'
};
