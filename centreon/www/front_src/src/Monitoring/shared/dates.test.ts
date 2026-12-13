import { toIntlLocale, toRelativeTime } from './dates';

const now = Date.parse('2026-12-13T12:00:00Z');
const ago = (seconds: number): string =>
  new Date(now - seconds * 1000).toISOString();

describe('toRelativeTime', () => {
  it.each([
    [0, 'now'],
    [45, 'now'],
    [5 * 60, '5 min. ago'],
    [3 * 3600 + 59 * 60, '3 hr. ago'],
    [24 * 3600, 'yesterday'],
    [3 * 24 * 3600, '3 days ago'],
    [14 * 24 * 3600, '2 wk. ago'],
    [400 * 24 * 3600, 'last yr.'],
    [60, '1 min. ago'],
    [29 * 24 * 3600, '4 wk. ago'],
    [45 * 24 * 3600, 'last mo.']
  ])('reads an age of %i seconds as "%s"', (seconds, expected) => {
    // Spaces vary with the ICU version: plain, or non-breaking.
    expect(
      toRelativeTime({ date: ago(seconds), locale: 'en', now })?.replace(
        /\s/gu,
        ' '
      )
    ).toBe(expected);
  });

  it('reads nothing from a date it cannot read', () => {
    expect(toRelativeTime({ date: 'garbage', locale: 'en', now })).toBeNull();
  });

  it('reads a time ahead of the clock as now', () => {
    expect(toRelativeTime({ date: ago(-30), locale: 'en', now })).toBe('now');
    expect(toRelativeTime({ date: ago(-2 * 3600), locale: 'en', now })).toBe(
      'now'
    );
  });

  it.each([
    [-30, 'now'],
    [-2 * 3600 - 59, 'in 2 hr.'],
    [-24 * 3600, 'tomorrow'],
    [-3 * 24 * 3600, 'in 3 days'],
    [3 * 3600, '3 hr. ago']
  ])(
    'reads a date %i seconds ago as "%s" when the future is allowed',
    (seconds, expected) => {
      expect(
        toRelativeTime({
          allowFuture: true,
          date: ago(seconds),
          locale: 'en',
          now
        })?.replace(/\s/gu, ' ')
      ).toBe(expected);
    }
  );

  it('speaks the language of the user', () => {
    // French separates the words with non-breaking spaces.
    expect(toRelativeTime({ date: ago(5 * 60), locale: 'fr', now })).toMatch(
      /^il\sy\sa\s5\smin$/
    );
  });
});

describe('toIntlLocale', () => {
  it.each([
    ['fr_FR', 'fr-FR'],
    ['fr_FR.UTF-8', 'fr-FR'],
    ['en-US', 'en-US'],
    [null, 'en'],
    ['', 'en'],
    ['not a locale!', 'en'],
    ['sr_Latn_RS', 'sr-Latn-RS']
  ])('turns %p into %p', (locale, expected) => {
    expect(toIntlLocale(locale)).toBe(expected);
  });
});
