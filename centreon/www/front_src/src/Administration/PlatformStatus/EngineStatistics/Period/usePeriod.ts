import type { Interval } from '@centreon/ui';

import dayjs from 'dayjs';
import { useEffect, useRef, useState } from 'react';

import type { Period } from '../models';
import { defaultPreset, getDates, type Preset } from './presets';

interface PeriodState {
  changeDate: (change: { date: Date; property: string }) => void;
  // what the pickers show: a date being typed may not be valid yet
  dates: Interval;
  // whether the dates picked are out of what the API gives
  isRefused: boolean;
  // moves a preset up to now, and tells whether there was one
  moveToNow: () => boolean;
  period: Period;
  // null once the dates are picked by hand
  preset: Preset | null;
  selectPreset: (preset: Preset) => void;
  zoom: (interval: Interval) => void;
}

// the limits of the API
const earliestStart = dayjs('2000-01-01T00:00:00Z');
const maximumDurationInYears = 5;

const isValid = ({ end, start }: Interval): boolean =>
  dayjs(end).isValid() &&
  dayjs(start).isValid() &&
  dayjs(start).isBefore(end) &&
  !dayjs(start).isBefore(earliestStart) &&
  !dayjs(end).isAfter(dayjs(start).add(maximumDurationInYears, 'year'));

const toDate = (date: Date): string => `${date.toISOString().slice(0, 19)}Z`;

const toPeriod = ({ end, start }: Interval): Period => ({
  end: toDate(end),
  start: toDate(start)
});

export const usePeriod = (): PeriodState => {
  const [preset, setPreset] = useState<Preset | null>(defaultPreset);
  const [dates, setDates] = useState<Interval>(() => getDates(defaultPreset));
  const [period, setPeriod] = useState<Period>(() => toPeriod(dates));

  const typing = useRef<ReturnType<typeof setTimeout>>(undefined);

  useEffect(() => () => clearTimeout(typing.current), []);

  const show = (newDates: Interval, newPreset: Preset | null): void => {
    clearTimeout(typing.current);
    setPreset(newPreset);
    setDates(newDates);
    setPeriod(toPeriod(newDates));
  };

  return {
    changeDate: ({ date, property }) => {
      clearTimeout(typing.current);
      const newDates = { ...dates, [property]: date };
      setPreset(null);
      setDates(newDates);
      if (isValid(newDates)) {
        typing.current = setTimeout(() => setPeriod(toPeriod(newDates)), 500);
      }
    },
    dates,
    isRefused: !isValid(dates),
    moveToNow: () => {
      if (preset === null) {
        return false;
      }
      show(getDates(preset), preset);

      return true;
    },
    period,
    preset,
    selectPreset: (newPreset) => show(getDates(newPreset), newPreset),
    zoom: (interval) => show(interval, null)
  };
};
