import type { StatusAvailability } from '../models';
import {
  getAvailability,
  getKnownDuration,
  getUnavailableDuration
} from './getAvailability';

const statuses = (
  up: number,
  down: number,
  downtime: number,
  undetermined: number
): Array<StatusAvailability> => {
  const known = up + down;
  const toKnown = (duration: number): number =>
    known > 0 ? (duration / known) * 100 : 0;

  return [
    {
      alerts: 0,
      duration: up,
      percentage: 0,
      percentageOfKnownTime: toKnown(up),
      status: 'up'
    },
    {
      alerts: 0,
      duration: down,
      percentage: 0,
      percentageOfKnownTime: toKnown(down),
      status: 'down'
    },
    {
      alerts: null,
      duration: downtime,
      percentage: 0,
      percentageOfKnownTime: null,
      status: 'downtime'
    },
    {
      alerts: null,
      duration: undetermined,
      percentage: 0,
      percentageOfKnownTime: null,
      status: 'undetermined'
    }
  ];
};

describe('availability', () => {
  it('is the share of the known time spent up', () => {
    expect(getAvailability(statuses(75, 25, 50, 100))).toBe(75);
  });

  it('does not depend on the order of the statuses', () => {
    const reversed = statuses(75, 25, 50, 100).reverse();

    expect(getAvailability(reversed)).toBe(75);
    expect(getUnavailableDuration(reversed)).toBe(25);
  });

  it('is zero when never up, and none when nothing is known', () => {
    expect(getAvailability(statuses(0, 25, 0, 0))).toBe(0);
    expect(getAvailability(statuses(0, 0, 50, 86_400))).toBeNull();
    expect(getAvailability([])).toBeNull();
  });

  it('leaves downtimes and undetermined time out of the unavailable time', () => {
    expect(getKnownDuration(statuses(75, 25, 50, 100))).toBe(100);
    expect(getUnavailableDuration(statuses(75, 25, 50, 100))).toBe(25);
    expect(getUnavailableDuration([])).toBe(0);
  });
});
