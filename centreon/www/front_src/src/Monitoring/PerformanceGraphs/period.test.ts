import {
  findRelativePeriod,
  relativePeriods,
  resolveRelativePeriod,
  toCustomPeriod
} from './period';

const now = new Date('2026-12-10T12:00:00.000Z');

describe('resolveRelativePeriod', () => {
  it('ends now and starts the length of the period before', () => {
    expect(resolveRelativePeriod('last_7_days', now)).toEqual({
      end: '2026-12-10T12:00:00.000Z',
      id: 'last_7_days',
      start: '2026-12-03T12:00:00.000Z'
    });
  });

  it('falls back to the last 24 hours for an unknown or missing id', () => {
    expect(resolveRelativePeriod('last_decade', now).id).toBe('last_24_h');
    expect(resolveRelativePeriod(null, now)).toEqual({
      end: '2026-12-10T12:00:00.000Z',
      id: 'last_24_h',
      start: '2026-12-09T12:00:00.000Z'
    });
  });
});

describe('periods', () => {
  it('has ids the API accepts for a saved graph', () => {
    relativePeriods.forEach(({ id }) => {
      expect(id).toMatch(/^[a-z0-9_]{1,32}$/);
    });
  });

  it('makes a picked range a custom period', () => {
    expect(
      toCustomPeriod({
        end: now,
        start: new Date('2026-12-10T10:00:00.000Z')
      }).id
    ).toBeNull();
    expect(findRelativePeriod(null)).toBeUndefined();
  });
});
