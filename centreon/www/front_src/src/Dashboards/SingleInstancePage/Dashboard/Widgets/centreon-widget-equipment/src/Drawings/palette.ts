import type { Condition } from '../models';

// Hardware is dark in both themes, and so are the lights on it.
export const hardware = {
  body: '#2b3040',
  edge: '#4a5168',
  empty: '#3f465c',
  label: '#c9cfde',
  outline: '#6b7590',
  recess: '#10131c',
  text: '#ffffff',
  usage: '#6eaff8'
};

export const conditionColors: Record<Condition, string> = {
  acknowledged: '#dfd2b9',
  critical: '#ff4a4a',
  downtime: '#b79ae0',
  ok: '#88b922',
  pending: '#1ebeb3',
  unknown: '#a6acbb',
  warning: '#fd9b27'
};

// A level is blue as long as nothing is wrong with it.
export const getLevelColor = (condition: Condition): string =>
  condition === 'ok' ? hardware.usage : conditionColors[condition];

// Not dark, whatever the theme: a sheet, a case, a window.
export const paper = '#ffffff';
export const glass = '#9fd0ff';
export const machine = '#f2c200';
export const cardboard = '#c79a62';
