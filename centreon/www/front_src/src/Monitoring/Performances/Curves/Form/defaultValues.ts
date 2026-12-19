import type { FormValues } from '../models';

// The graph engine's own defaults, as the legacy form offered them.
export const defaultLineColor = '#0000FF';
export const defaultTransparency = 80;

export const defaultValues: FormValues = {
  areaColor: '',
  colorMode: 'manual',
  comment: '',
  isDefault: false,
  isFilled: false,
  isInverted: false,
  isStacked: false,
  legend: '',
  lineColor: defaultLineColor,
  metricName: '',
  name: '',
  order: '',
  roundMinMax: false,
  scope: 'all',
  service: null,
  showAverage: true,
  showMaximum: false,
  showMinimum: false,
  transparency: defaultTransparency,
  wasDefault: false
};
