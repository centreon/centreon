import { isDay, parsePeriod, toPeriodSearchParams } from './period';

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
