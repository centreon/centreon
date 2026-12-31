import dayjs from 'dayjs';

import {
  labelLast3Hours,
  labelLast6Months,
  labelLast7Days,
  labelLast31Days,
  labelLastDay,
  labelLastYear
} from '../translatedLabels';

export interface Preset {
  duration: [number, 'day' | 'hour' | 'month' | 'year'];
  label: string;
}

export const presets: Array<Preset> = [
  { duration: [3, 'hour'], label: labelLast3Hours },
  { duration: [1, 'day'], label: labelLastDay },
  { duration: [7, 'day'], label: labelLast7Days },
  { duration: [31, 'day'], label: labelLast31Days },
  { duration: [6, 'month'], label: labelLast6Months },
  { duration: [1, 'year'], label: labelLastYear }
];

export const defaultPreset = presets[1];

// What the preset covers now.
export const getDates = ({
  duration: [value, unit]
}: Preset): { end: Date; start: Date } => {
  const now = dayjs();

  return { end: now.toDate(), start: now.subtract(value, unit).toDate() };
};
