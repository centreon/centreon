import type { StatusAvailability } from '../models';

// The time spent available: up for a host, OK for a service.
const findAvailable = (
  statuses: Array<StatusAvailability>
): StatusAvailability | undefined =>
  statuses.find(({ status }) => status === 'up' || status === 'ok');

// The availability: the share of the known time spent up, or OK, scheduled
// downtimes left out; none when no status is known.
export const getAvailability = (
  statuses: Array<StatusAvailability>
): number | null =>
  getKnownDuration(statuses) > 0
    ? (findAvailable(statuses)?.percentageOfKnownTime ?? null)
    : null;

// The time spent in a known status, outside scheduled downtimes.
export const getKnownDuration = (statuses: Array<StatusAvailability>): number =>
  statuses.reduce(
    (total, { duration, percentageOfKnownTime }) =>
      percentageOfKnownTime === null ? total : total + duration,
    0
  );

// The known time spent in any other status than up, or OK.
export const getUnavailableDuration = (
  statuses: Array<StatusAvailability>
): number =>
  getKnownDuration(statuses) - (findAvailable(statuses)?.duration ?? 0);
