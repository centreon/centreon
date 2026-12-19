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

/** A range of dates, as a link names it or a zoom gives it. */
export interface Range {
  end: Date;
  start: Date;
}

/** A fixed range, as picked in the calendar, zoomed into or reached by a deep link: `id` is null. */
export const toCustomPeriod = ({ start, end }: Range): Period => ({
  end: end.toISOString(),
  id: null,
  start: start.toISOString()
});

/**
 * The period a page opens on: the range the link names; else the relative period the link names, as of now; else
 * the period kept from a previous visit (`current`), a relative one resolved again as of now so that "Last 24 hours"
 * is not stuck at the time of that visit, a fixed range kept as is; else the default period.
 */
export const getOpeningPeriod = ({
  current,
  now = new Date(),
  periodId,
  range
}: {
  current: Period | null;
  now?: Date;
  periodId?: string | null;
  range: Range | null;
}): Period => {
  if (range) {
    return toCustomPeriod(range);
  }
  if (findRelativePeriod(periodId)) {
    return resolveRelativePeriod(periodId, now);
  }

  return current && current.id === null
    ? current
    : resolveRelativePeriod(current?.id, now);
};

const isSamePeriod = (first: Period, second: Period): boolean =>
  first.id === second.id &&
  first.start === second.start &&
  first.end === second.end;

/**
 * Where zooms started from: the period before the first of a series of zooms, and the period the last one gave. The
 * series ends as soon as the period changes another way, such as picking a period above the charts.
 */
export interface Zoom {
  base: Period;
  zoomed: Period;
}

/**
 * The period a range dragged over a chart gives, and the zoom it continues: the base is kept through successive
 * zooms, so that resetting comes back to the period before the first one.
 */
export const zoomInto = ({
  current,
  range,
  zoom
}: {
  current: Period;
  range: Range;
  zoom: Zoom | null;
}): Zoom => ({
  base: zoom && isSamePeriod(zoom.zoomed, current) ? zoom.base : current,
  zoomed: toCustomPeriod(range)
});

/** Whether the period is still the one the zoom gave, so that resetting it means something. */
export const isZoomed = ({
  period,
  zoom
}: {
  period: Period | null;
  zoom: Zoom | null;
}): boolean =>
  zoom !== null && period !== null && isSamePeriod(zoom.zoomed, period);

/** The period before the zoom: a relative one resolved again as of now, a fixed range as it was. */
export const resetZoom = (zoom: Zoom, now: Date = new Date()): Period =>
  zoom.base.id === null ? zoom.base : resolveRelativePeriod(zoom.base.id, now);

/** The periods "Analyze trends" stacks, shortest first, to compare the short term with the long term. */
export const trendPeriods: Array<
  Pick<RelativePeriod, 'amount' | 'largeName' | 'unit'>
> = [
  { amount: 6, largeName: labelLast6Hours, unit: 'hour' },
  { amount: 24, largeName: labelLastDay, unit: 'hour' },
  { amount: 1, largeName: labelLastWeek, unit: 'week' },
  { amount: 1, largeName: labelLastMonth, unit: 'month' }
];
