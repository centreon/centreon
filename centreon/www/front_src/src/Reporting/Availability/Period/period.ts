import { includes } from 'ramda';

import { type PeriodPreset, type PeriodQuery, periodPresets } from '../models';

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
