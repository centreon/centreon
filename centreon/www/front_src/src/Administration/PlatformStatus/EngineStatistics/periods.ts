import dayjs from 'dayjs';

import {
  labelLast3Hours,
  labelLast6Months,
  labelLastYear
} from './translatedLabels';

// Next to the day, the week and the month of the period selector.
export const extraPeriods = [
  {
    dateTimeFormat: 'LT',
    getStart: (): Date => dayjs().subtract(3, 'hour').toDate(),
    id: 'last_3_h',
    largeName: labelLast3Hours,
    name: labelLast3Hours
  },
  {
    dateTimeFormat: 'L',
    getStart: (): Date => dayjs().subtract(6, 'month').toDate(),
    id: 'last_6_months',
    largeName: labelLast6Months,
    name: labelLast6Months
  },
  {
    dateTimeFormat: 'L',
    getStart: (): Date => dayjs().subtract(1, 'year').toDate(),
    id: 'last_year',
    largeName: labelLastYear,
    name: labelLastYear
  }
];
