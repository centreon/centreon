import {
  getDaysToCome,
  getPeriodDays,
  isDay,
  parsePeriod,
  toPeriodSearchParams
} from './period';

describe('period', () => {
  it('reads whole days when both are real days', () => {
    expect(
      parsePeriod(new URLSearchParams('start=2026-11-02&end=2026-11-08'))
    ).toEqual({ end: '2026-11-08', start: '2026-11-02' });
  });

  it('reads a preset otherwise', () => {
    expect(parsePeriod(new URLSearchParams('period=last_month'))).toEqual({
      preset: 'last_month'
    });
    expect(
      parsePeriod(new URLSearchParams('period=this_week&start=2026-11-02'))
    ).toEqual({ preset: 'this_week' });
  });

  it('falls back to yesterday', () => {
    expect(parsePeriod(new URLSearchParams(''))).toEqual({
      preset: 'yesterday'
    });
    expect(parsePeriod(new URLSearchParams('period=last_week'))).toEqual({
      preset: 'yesterday'
    });
    expect(
      parsePeriod(new URLSearchParams('start=2026-02-30&end=2026-03-02'))
    ).toEqual({ preset: 'yesterday' });
  });

  it('tells a real day', () => {
    expect(isDay('2028-02-29')).toBe(true);
    expect(isDay('2026-02-29')).toBe(false);
    expect(isDay('2026-1-02')).toBe(false);
    expect(isDay(null)).toBe(false);
  });

  it('lists the calendar days of the platform, whatever the clock changes', () => {
    // 2026-10-25 lasts 25 hours in Paris
    expect(
      getPeriodDays({
        end: '2026-10-27T00:00:00+01:00',
        start: '2026-10-24T00:00:00+02:00'
      })
    ).toEqual(['2026-10-24', '2026-10-25', '2026-10-26']);
    expect(
      getPeriodDays({
        end: '2027-01-01T00:00:00+01:00',
        start: '2026-01-01T00:00:00+01:00'
      })
    ).toHaveLength(365);
  });

  it('lists the days left in the current week, month or year only', () => {
    const month = {
      end: '2026-02-26T00:00:00+01:00',
      start: '2026-02-01T00:00:00+01:00'
    };
    expect(getDaysToCome({ ...month, preset: 'this_month' })).toEqual([
      '2026-02-26',
      '2026-02-27',
      '2026-02-28'
    ]);
    expect(
      getDaysToCome({
        end: '2026-12-31T00:00:00+01:00',
        preset: 'this_week',
        start: '2026-12-28T00:00:00+01:00'
      })
    ).toEqual(['2026-12-31', '2027-01-01', '2027-01-02', '2027-01-03']);
    expect(
      getDaysToCome({
        end: '2026-12-31T00:00:00+01:00',
        preset: 'this_year',
        start: '2026-01-01T00:00:00+01:00'
      })
    ).toEqual(['2026-12-31']);
    // on the first day of a month, the report is on the whole previous one
    expect(
      getDaysToCome({
        ...month,
        end: '2026-03-01T00:00:00+01:00',
        preset: 'this_month'
      })
    ).toEqual([]);
    expect(getDaysToCome({ ...month, preset: 'last_30_days' })).toEqual([]);
    expect(getDaysToCome({ ...month, preset: null })).toEqual([]);
  });

  it('clears the parameters of the other kind of period', () => {
    expect(toPeriodSearchParams({ preset: 'yesterday' })).toEqual({
      end: null,
      period: 'yesterday',
      start: null
    });
    expect(
      toPeriodSearchParams({ end: '2026-11-08', start: '2026-11-02' })
    ).toEqual({ end: '2026-11-08', period: null, start: '2026-11-02' });
  });
});
