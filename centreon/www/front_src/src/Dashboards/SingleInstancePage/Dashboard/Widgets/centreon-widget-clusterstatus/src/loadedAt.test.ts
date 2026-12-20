import { formatLoadedAt } from './loadedAt';

const formatters = {
  toDate: (date: Date): string => date.toISOString().slice(0, 10),
  toDateTime: (date: Date): string => date.toISOString().slice(0, 16),
  toTime: (date: Date): string => date.toISOString().slice(11, 16)
};

describe('formatLoadedAt', () => {
  it('gives the time alone for a load of today', () => {
    expect(
      formatLoadedAt({
        ...formatters,
        date: new Date('2026-12-20T08:15:00Z'),
        now: new Date('2026-12-20T17:00:00Z')
      })
    ).toBe('08:15');
  });

  it('gives the date as well for a load of another day', () => {
    expect(
      formatLoadedAt({
        ...formatters,
        date: new Date('2026-12-19T23:50:00Z'),
        now: new Date('2026-12-20T00:10:00Z')
      })
    ).toBe('2026-12-19T23:50');
  });
});
