import { userAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';

const units = ['byte', 'kilobyte', 'megabyte', 'gigabyte', 'terabyte'];

interface SizeFormat {
  // 6.5M, for what does not need every digit
  toCompact: (value: number) => string;
  toPercentage: (share: number, digits?: number) => string;
  toSize: (bytes: number | null) => string;
}

// Sizes as people read them, in their language.
export const useSize = (): SizeFormat => {
  const { locale } = useAtomValue(userAtom);
  const language = (locale ?? 'en').replace('_', '-');

  return {
    toCompact: (value) =>
      new Intl.NumberFormat(language, {
        maximumFractionDigits: 1,
        notation: 'compact'
      }).format(value),
    toPercentage: (share, digits = 1) =>
      new Intl.NumberFormat(language, {
        maximumFractionDigits: digits,
        style: 'percent'
      }).format(share),
    toSize: (bytes) => {
      if (bytes === null) {
        return '-';
      }
      const power =
        bytes < 1
          ? 0
          : Math.min(
              units.length - 1,
              Math.floor(Math.log(bytes) / Math.log(1024))
            );
      const value = bytes / 1024 ** power;

      return new Intl.NumberFormat(language, {
        maximumFractionDigits: power === 0 || value >= 100 ? 0 : 1,
        style: 'unit',
        unit: units[power],
        unitDisplay: power === 0 ? 'long' : 'short'
      }).format(value);
    }
  };
};
