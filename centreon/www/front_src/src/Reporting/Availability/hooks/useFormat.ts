import { useLocaleDateTimeFormat } from '@centreon/ui';
import { userAtom } from '@centreon/ui-context';

import dayjs from 'dayjs';
import localizedFormat from 'dayjs/plugin/localizedFormat';
import { useAtomValue } from 'jotai';

import { formatPercentage } from '../Summary/formatPercentage';

dayjs.extend(localizedFormat);

interface Format {
  // a calendar day of the platform, YYYY-MM-DD, as dayjs formats it: a date,
  // with no time zone to convert it from
  toDay: (day: string, format: 'll' | 'LL') => string;
  toNumber: (value: number) => string;
  toPercentage: (value: number) => string;
  // the two largest units of a duration in seconds: 2d 10h
  toShortDuration: (duration: number) => string;
}

// The figures and the days of a report, written in the user's locale.
export const useFormat = (): Format => {
  const { locale: userLocale } = useAtomValue(userAtom);
  const { toHumanizedDuration } = useLocaleDateTimeFormat();
  const locale = userLocale ?? 'en';

  return {
    toDay: (day, format) =>
      dayjs(day).locale(locale.substring(0, 2)).format(format),
    toNumber: (value) =>
      new Intl.NumberFormat(locale.replace('_', '-')).format(value),
    toPercentage: (value) => formatPercentage({ locale, value }),
    toShortDuration: (duration) =>
      duration > 0
        ? toHumanizedDuration(duration).split(' ').slice(0, 2).join(' ')
        : '-'
  };
};
