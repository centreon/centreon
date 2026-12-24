import { formatPercentage } from './formatPercentage';

describe('formatPercentage', () => {
  it('writes a percentage in the user locale, to 2 decimals at most', () => {
    expect(formatPercentage({ locale: 'en_US', value: 34.66 })).toBe('34.66%');
    expect(formatPercentage({ locale: 'fr_FR', value: 34.6 })).toBe('34,6%');
    expect(formatPercentage({ locale: 'en', value: 100 })).toBe('100%');
  });
});
