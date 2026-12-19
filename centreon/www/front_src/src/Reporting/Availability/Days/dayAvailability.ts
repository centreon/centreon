import type { DayAvailability } from '../models';

// The availability of a day: the share of its known time spent up, or OK;
// none when nothing is known that day.
export const getDayAvailability = (day: DayAvailability): number | null => {
  const [available] = day.statuses;
  const known = day.statuses.some(
    ({ duration, percentageOfKnownTime }) =>
      percentageOfKnownTime !== null && duration > 0
  );

  return known ? (available?.percentageOfKnownTime ?? null) : null;
};

export type DayLevel = 'available' | 'degraded' | 'unavailable' | 'unknown';

// Fully available, mostly, or not: as a status colour.
export const getDayLevel = (availability: number | null): DayLevel => {
  if (availability === null) {
    return 'unknown';
  }
  if (availability >= 99.9) {
    return 'available';
  }

  return availability >= 95 ? 'degraded' : 'unavailable';
};
