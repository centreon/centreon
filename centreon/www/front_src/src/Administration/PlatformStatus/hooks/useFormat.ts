import { useLocaleDateTimeFormat } from '@centreon/ui';
import { userAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';

interface Format {
  // to the second, as the figures move that fast; a dash for what never was
  toDate: (date: string | null) => string;
  toNumber: (value: number) => string;
}

export const useFormat = (): Format => {
  const { locale } = useAtomValue(userAtom);
  const { format } = useLocaleDateTimeFormat();

  return {
    toDate: (date) =>
      date === null ? '-' : format({ date, formatString: 'L LTS' }),
    toNumber: (value) =>
      new Intl.NumberFormat((locale ?? 'en').replace('_', '-'), {
        maximumFractionDigits: 2
      }).format(value)
  };
};
