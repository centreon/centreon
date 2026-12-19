import type { DayAvailability } from '../models';
import { getDayAvailability, getDayLevel } from './dayAvailability';

const day = (
  up: number,
  down: number,
  undetermined: number
): DayAvailability => {
  const known = up + down;

  return {
    date: '2026-11-02',
    end: '2026-11-03T00:00:00+00:00',
    start: '2026-11-02T00:00:00+00:00',
    statuses: [
      {
        alerts: 0,
        duration: up,
        percentage: 0,
        percentageOfKnownTime: known > 0 ? (up / known) * 100 : 0,
        status: 'up'
      },
      {
        alerts: 0,
        duration: down,
        percentage: 0,
        percentageOfKnownTime: known > 0 ? (down / known) * 100 : 0,
        status: 'down'
      },
      {
        alerts: null,
        duration: undetermined,
        percentage: 0,
        percentageOfKnownTime: null,
        status: 'undetermined'
      }
    ],
    totalAlerts: 0
  };
};

describe('day availability', () => {
  it('is the share of the known time spent up', () => {
    expect(getDayAvailability(day(75, 25, 100))).toBe(75);
  });

  it('is none when nothing is known that day', () => {
    expect(getDayAvailability(day(0, 0, 86_400))).toBeNull();
  });

  it('levels a day as a status colour', () => {
    expect(getDayLevel(100)).toBe('available');
    expect(getDayLevel(99.5)).toBe('degraded');
    expect(getDayLevel(95)).toBe('degraded');
    expect(getDayLevel(94.99)).toBe('unavailable');
    expect(getDayLevel(null)).toBe('unknown');
  });
});
