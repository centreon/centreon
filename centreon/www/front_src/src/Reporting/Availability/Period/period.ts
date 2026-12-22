import dayjs, { type ManipulateType } from 'dayjs';
import { includes, times } from 'ramda';

import {
  type PeriodPreset,
  type PeriodQuery,
  periodPresets,
  type ReportingPeriod
} from '../models';

export const defaultPeriod: PeriodQuery = { preset: 'yesterday' };

const dayPattern = /^\d{4}-\d{2}-\d{2}$/;

// A real day, YYYY-MM-DD: 2026-02-30 is not one.
export const isDay = (value: string | null): value is string => {
  if (value === null || !dayPattern.test(value)) {
    return false;
  }

  const date = new Date(`${value}T00:00:00Z`);

  return !Number.isNaN(date.getTime()) && date.toISOString().startsWith(value);
};

const isPreset = (value: string | null): value is PeriodPreset =>
  includes(value, periodPresets);

// The period of the URL: whole days when both are days, else a preset,
// yesterday by default.
export const parsePeriod = (searchParams: URLSearchParams): PeriodQuery => {
  const start = searchParams.get('start');
  const end = searchParams.get('end');
  if (isDay(start) && isDay(end)) {
    return { end, start };
  }

  const preset = searchParams.get('period');

  return isPreset(preset) ? { preset } : defaultPeriod;
};

// The URL parameters of a period, those of the other kind cleared.
export const toPeriodSearchParams = (
  period: PeriodQuery
): Record<string, string | null> =>
  'preset' in period
    ? { end: null, period: period.preset, start: null }
    : { end: period.end, period: null, start: period.start };

export const isCustomPeriod = (
  period: PeriodQuery
): period is { end: string; start: string } => !('preset' in period);

// The calendar days of a period, YYYY-MM-DD, oldest first. The API dates its
// bounds in the time zone of the platform, the end one after the last day.
export const getPeriodDays = ({
  end,
  start
}: Pick<ReportingPeriod, 'end' | 'start'>): Array<string> => {
  const first = dayjs(start.substring(0, 10));
  const count = dayjs(end.substring(0, 10)).diff(first, 'day', true);

  return times(
    (index) => first.add(index, 'day').format('YYYY-MM-DD'),
    Math.round(count)
  );
};

const currentUnits: Partial<Record<PeriodPreset, ManipulateType>> = {
  this_month: 'month',
  this_week: 'week',
  this_year: 'year'
};

// The days left in the current week, month or year, YYYY-MM-DD: its report
// stops at yesterday. None for the other periods.
export const getDaysToCome = ({
  end,
  preset,
  start
}: Pick<ReportingPeriod, 'end' | 'preset' | 'start'>): Array<string> => {
  const unit = preset === null ? undefined : currentUnits[preset];

  return unit === undefined
    ? []
    : getPeriodDays({
        end: dayjs(start.substring(0, 10)).add(1, unit).format('YYYY-MM-DD'),
        start: end
      });
};
