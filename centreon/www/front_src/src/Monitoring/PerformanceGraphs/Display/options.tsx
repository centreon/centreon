import AreaChartOutlinedIcon from '@mui/icons-material/AreaChartOutlined';
import AutoGraphOutlinedIcon from '@mui/icons-material/AutoGraphOutlined';
import BarChartOutlinedIcon from '@mui/icons-material/BarChartOutlined';
import ShowChartOutlinedIcon from '@mui/icons-material/ShowChartOutlined';
import StackedBarChartOutlinedIcon from '@mui/icons-material/StackedBarChartOutlined';

import type { ReactNode } from 'react';

import {
  label5Minutes,
  labelArea,
  labelAsCurveTemplates,
  labelAuto,
  labelAverage,
  labelBars,
  labelIntervalFifteenMinutes,
  labelIntervalOneDay,
  labelIntervalOneHour,
  labelIntervalOneWeek,
  labelIntervalSixHours,
  labelIntervalThirtyMinutes,
  labelIntervalThreeHours,
  labelIntervalTwelveHours,
  labelLine,
  labelMaximum,
  labelMinimum,
  labelSmooth,
  labelStackedBars,
  labelSteps,
  labelStraight
} from '../translatedLabels';
import type {
  ChartType,
  CurveShape,
  SamplingAggregation,
  SamplingInterval
} from './models';

/** Label keys and icons of the display choices, shared by the display menu, the legend menu and the dialogs. */
export const chartTypeOptions: Record<
  ChartType,
  {
    Icon: (props: { fontSize?: 'small' | 'inherit' }) => ReactNode;
    label: string;
  }
> = {
  area: { Icon: AreaChartOutlinedIcon, label: labelArea },
  bar: { Icon: BarChartOutlinedIcon, label: labelBars },
  line: { Icon: ShowChartOutlinedIcon, label: labelLine },
  'stacked-bar': { Icon: StackedBarChartOutlinedIcon, label: labelStackedBars },
  template: { Icon: AutoGraphOutlinedIcon, label: labelAsCurveTemplates }
};

export const curveShapeLabels: Record<CurveShape, string> = {
  linear: labelStraight,
  natural: labelSmooth,
  step: labelSteps
};

export const intervalLabels: Record<SamplingInterval, string> = {
  '1d': labelIntervalOneDay,
  '1h': labelIntervalOneHour,
  '1w': labelIntervalOneWeek,
  '3h': labelIntervalThreeHours,
  '5m': label5Minutes,
  '6h': labelIntervalSixHours,
  '12h': labelIntervalTwelveHours,
  '15m': labelIntervalFifteenMinutes,
  '30m': labelIntervalThirtyMinutes,
  auto: labelAuto
};

export const aggregationLabels: Record<SamplingAggregation, string> = {
  avg: labelAverage,
  max: labelMaximum,
  min: labelMinimum
};
