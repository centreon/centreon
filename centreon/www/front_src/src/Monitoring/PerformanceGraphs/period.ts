import dayjs, { type ManipulateType } from 'dayjs';

import {
  label1Day,
  label1Year,
  label3Hours,
  label3Months,
  label7Days,
  label12Hours,
  label31Days,
  labelLast3Hours,
  labelLast3Months,
  labelLast6Hours,
  labelLast7Days,
  labelLast12Hours,
  labelLast31Days,
  labelLastDay,
  labelLastMonth,
  labelLastWeek,
  labelLastYear
} from './translatedLabels';

/**
 * The period a chart shows. `id` names the relative period it was resolved
 * from, null for a range picked or zoomed into.
 */
export interface Period {
  end: string;
  id: string | null;
  start: string;
}

/** A period ending now, offered as a button above the chart. */
export interface RelativePeriod {
  /** With `unit`, how far back from now the period starts, in dayjs terms. */
  amount: number;
  /** The closest "time period" option of the dashboard graph widget, in hours. */
  dashboardHours: number;
  /** Stable key, stored in saved graphs as `time_period`. */
  id: string;
  /** Full label, for tooltips and the saved graphs list. */
  largeName: string;
  /** Short label of the button. */
  name: string;
  unit: ManipulateType;
}

/** The relative periods offered, as on the former PHP Graphs page; all fit within maxPeriodDays. */
export const relativePeriods: Array<RelativePeriod> = [
  {
    amount: 3,
    dashboardHours: 3,
    id: 'last_3_h',
    largeName: labelLast3Hours,
    name: label3Hours,
    unit: 'hour'
  },
  {
    amount: 12,
    dashboardHours: 12,
    id: 'last_12_h',
    largeName: labelLast12Hours,
    name: label12Hours,
    unit: 'hour'
  },
  {
    amount: 24,
    dashboardHours: 24,
    id: 'last_24_h',
    largeName: labelLastDay,
    name: label1Day,
    unit: 'hour'
  },
  {
    amount: 7,
    dashboardHours: 7 * 24,
    id: 'last_7_days',
    largeName: labelLast7Days,
    name: label7Days,
    unit: 'day'
  },
  {
    amount: 31,
    dashboardHours: 30 * 24,
    id: 'last_31_days',
    largeName: labelLast31Days,
    name: label31Days,
    unit: 'day'
  },
  {
    amount: 3,
    dashboardHours: 3 * 30 * 24,
    id: 'last_3_months',
    largeName: labelLast3Months,
    name: label3Months,
    unit: 'month'
  },
  {
    amount: 1,
    dashboardHours: 12 * 30 * 24,
    id: 'last_year',
    largeName: labelLastYear,
    name: label1Year,
    unit: 'year'
  }
];

/** The period the page opens on the first time, and the fallback for an unknown id. */
export const defaultRelativePeriodId = 'last_24_h';

/** The relative period of the given id, if it is one; undefined for null, which marks a fixed range. */
export const findRelativePeriod = (
  id: string | null | undefined
): RelativePeriod | undefined =>
  relativePeriods.find((period) => period.id === id);

/**
 * The dates of a relative period ending at `now`. An unknown id, such as one saved by a later version, gives the
 * default period rather than an error.
 */
export const resolveRelativePeriod = (
  id: string | null | undefined,
  now: Date = new Date()
): Period => {
  const period =
    findRelativePeriod(id) ??
    (findRelativePeriod(defaultRelativePeriodId) as RelativePeriod);
  const end = dayjs(now);

  return {
    end: end.toISOString(),
    id: period.id,
    start: end.subtract(period.amount, period.unit).toISOString()
  };
};

/** A fixed range, as picked in the calendar, zoomed into or reached by a deep link: `id` is null. */
export const toCustomPeriod = ({
  start,
  end
}: {
  end: Date;
  start: Date;
}): Period => ({
  end: end.toISOString(),
  id: null,
  start: start.toISOString()
});

/** The periods "Analyze trends" stacks, shortest first, to compare the short term with the long term. */
export const trendPeriods: Array<
  Pick<RelativePeriod, 'amount' | 'largeName' | 'unit'>
> = [
  { amount: 6, largeName: labelLast6Hours, unit: 'hour' },
  { amount: 24, largeName: labelLastDay, unit: 'hour' },
  { amount: 1, largeName: labelLastWeek, unit: 'week' },
  { amount: 1, largeName: labelLastMonth, unit: 'month' }
];
