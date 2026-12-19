import {
  findRelativePeriod,
  getOpeningPeriod,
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

describe('getOpeningPeriod', () => {
  const range = {
    end: new Date('2026-12-10T10:00:00.000Z'),
    start: new Date('2026-12-10T08:00:00.000Z')
  };
  const kept = {
    end: '2026-12-01T10:00:00.000Z',
    id: 'last_7_days',
    start: '2026-11-24T10:00:00.000Z'
  };

  it('opens on the range of the link, else on its relative period', () => {
    expect(
      getOpeningPeriod({ current: kept, now, periodId: 'last_3_h', range })
    ).toEqual(toCustomPeriod(range));
    expect(
      getOpeningPeriod({
        current: kept,
        now,
        periodId: 'last_3_h',
        range: null
      })
    ).toEqual(resolveRelativePeriod('last_3_h', now));
  });

  it('refreshes a relative period kept from a previous visit, and keeps a fixed range', () => {
    expect(getOpeningPeriod({ current: kept, now, range: null })).toEqual(
      resolveRelativePeriod('last_7_days', now)
    );
    const fixed = toCustomPeriod(range);
    expect(getOpeningPeriod({ current: fixed, now, range: null })).toBe(fixed);
    expect(getOpeningPeriod({ current: null, now, range: null })).toEqual(
      resolveRelativePeriod('last_24_h', now)
    );
  });
});
