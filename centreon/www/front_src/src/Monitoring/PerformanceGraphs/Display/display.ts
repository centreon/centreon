import type { LineChartData, LineStyle, Metric } from '@centreon/ui';

import {
  type ChartType,
  type CurveShape,
  fixedIntervals,
  type GraphDisplay,
  intervalSeconds,
  type SamplingInterval,
  type SeriesDisplay,
  type SeriesType
} from './models';

/** The most points an interval may cut a period into before it is too fine to read. */
export const maxPoints = 1_000;

/** A bar every 6 pixels at most, as Grafana fits its points to the width of the chart. */
const pixelsPerBar = 6;

/**
 * How many bars the chart has room for: the chart is about the width of the window, less the picker. Between 40
 * and 400, whatever the screen.
 */
export const getMaxBars = (windowWidth: number): number =>
  Math.min(400, Math.max(40, Math.floor((windowWidth - 440) / pixelsPerBar)));

export interface SeriesStyle {
  curve: CurveShape;
  type: ChartType;
}

/** How one curve is drawn: as its own override says, else as the whole chart. */
export const getSeriesStyle = (
  display: GraphDisplay,
  metricId: number
): SeriesStyle => {
  const override = display.series.find(
    (series) => series.metricId === metricId
  );

  return override
    ? { curve: override.curve, type: override.type }
    : { curve: display.curve, type: display.type };
};

export const isBarType = (type: ChartType): boolean =>
  type === 'bar' || type === 'stacked-bar';

export const hasBars = (
  display: GraphDisplay,
  metricIds: Array<number>
): boolean =>
  metricIds.some((metricId) =>
    isBarType(getSeriesStyle(display, metricId).type)
  );

/**
 * The finest interval the chart has room for: on a wide screen, 5 minutes over a day, 30 minutes over a week, 3 hours
 * over a month.
 */
export const getBarInterval = (
  periodSeconds: number,
  maxBars: number
): Exclude<SamplingInterval, 'auto'> =>
  fixedIntervals.find(
    (interval) => periodSeconds / intervalSeconds[interval] <= maxBars
  ) ?? '1w';

const fits = (interval: SamplingInterval, periodSeconds: number): boolean =>
  interval !== 'auto' &&
  getIntervalAvailability(interval, periodSeconds) === 'available';

/**
 * The interval lines and areas are drawn at: as stored for Auto, else the one chosen. One that no longer fits the
 * period, the period having changed since, counts as Auto.
 */
export const getLineInterval = (
  display: GraphDisplay,
  periodSeconds: number
): SamplingInterval =>
  fits(display.interval, periodSeconds) ? display.interval : 'auto';

/**
 * The interval bars are drawn at: one bar per stored point would be too thin to read, so Auto, or a choice that no
 * longer fits the period, gets an interval fit for the period.
 */
export const getBarSamplingInterval = (
  display: GraphDisplay,
  periodSeconds: number,
  maxBars: number
): Exclude<SamplingInterval, 'auto'> =>
  display.barInterval !== 'auto' && fits(display.barInterval, periodSeconds)
    ? display.barInterval
    : getBarInterval(periodSeconds, maxBars);

/** The bars are this wide at most, however few they are. */
export const maxBarWidth = 12;

/**
 * The share of each time step left empty around its bars: bars at most 12 pixels wide per curve side by side, and
 * at most 80% of the step; clamped to [0.2, 0.95].
 */
export const getBarPadding = ({
  chartWidth,
  points,
  barsPerStep
}: {
  barsPerStep: number;
  chartWidth: number;
  points: number;
}): number => {
  if (chartWidth <= 0 || points === 0) {
    return 0.5;
  }
  const step = chartWidth / points;
  const barsWidth = Math.min(
    maxBarWidth * Math.max(barsPerStep, 1),
    step * 0.8
  );

  return Math.min(0.95, Math.max(0.2, 1 - barsWidth / step));
};

/** Bars side by side in one step: each bar curve, and the stacked bars as one. */
export const getBarsPerStep = (
  display: GraphDisplay,
  metricIds: Array<number>
): number => {
  const types = metricIds.map((id) => getSeriesStyle(display, id).type);

  return (
    types.filter((type) => type === 'bar').length +
    (types.includes('stacked-bar') ? 1 : 0)
  );
};

export type IntervalAvailability = 'available' | 'tooFine' | 'tooCoarse';

/** An interval cutting the period into thousands of points, or into less than two, draws nothing useful. */
export const getIntervalAvailability = (
  interval: SamplingInterval,
  periodSeconds: number
): IntervalAvailability => {
  if (interval === 'auto') {
    return 'available';
  }
  const points = periodSeconds / intervalSeconds[interval];

  if (points > maxPoints) {
    return 'tooFine';
  }

  return points < 2 ? 'tooCoarse' : 'available';
};

const toChartMetric = (
  metric: Metric,
  type: ChartType,
  stackOrder: number
): Metric => {
  const { ds_data: dsData } = metric;

  switch (type) {
    case 'line':
      return {
        ...metric,
        displayAs: 'line',
        ds_data: { ...dsData, ds_filled: false, ds_stack: false }
      };
    case 'area':
      return {
        ...metric,
        displayAs: 'line',
        ds_data: { ...dsData, ds_filled: true, ds_stack: false }
      };
    case 'bar':
      return {
        ...metric,
        displayAs: 'bar',
        ds_data: { ...dsData, ds_stack: false }
      };
    case 'stacked-bar':
      return {
        ...metric,
        displayAs: 'bar',
        ds_data: { ...dsData, ds_order: String(stackOrder), ds_stack: true }
      };
    default:
      // as the curve template says
      return metric;
  }
};

export interface DisplayedChart {
  barStyle: { opacity: number; radius: number };
  data: LineChartData;
  lineStyle: Array<LineStyle & { metricId: number }>;
}

/** The chart data and styles that draw each curve as the display asks. */
export const applyDisplay = (
  data: LineChartData,
  display: GraphDisplay
): DisplayedChart => {
  const styles = data.metrics.map(({ metric_id }) =>
    getSeriesStyle(display, metric_id)
  );

  return {
    barStyle: { opacity: 0.85, radius: 0.06 },
    data: {
      ...data,
      metrics: data.metrics.map((metric, index) =>
        toChartMetric(metric, styles[index].type, index + 1)
      )
    },
    lineStyle: data.metrics.map(({ metric_id }, index) => ({
      curve: styles[index].curve,
      lineWidth: 1.5,
      metricId: metric_id
    }))
  };
};

/**
 * Sets how one curve is drawn. A curve set back to how the whole chart is drawn loses its override, so that changing
 * the chart later changes it too.
 */
export const withSeriesStyle = (
  display: GraphDisplay,
  metricId: number,
  style: { curve?: CurveShape; type?: SeriesType }
): GraphDisplay => {
  const current = getSeriesStyle(display, metricId);
  const next: SeriesDisplay = {
    curve: style.curve ?? current.curve,
    metricId,
    type:
      style.type ??
      (current.type === 'template' ? 'line' : (current.type as SeriesType))
  };
  const others = display.series.filter(
    (series) => series.metricId !== metricId
  );
  const sameAsChart =
    next.type === display.type && next.curve === display.curve;

  return { ...display, series: sameAsChart ? others : [...others, next] };
};

/** The overrides of the metrics still in the graph only. */
export const forMetrics = (
  display: GraphDisplay,
  metricIds: Array<number>
): GraphDisplay => ({
  ...display,
  series: display.series.filter(({ metricId }) => metricIds.includes(metricId))
});

/** The style most curves are drawn with, for a widget that draws them all alike. */
export const getMainType = (
  display: GraphDisplay,
  metricIds: Array<number>
): { isMixed: boolean; type: ChartType } => {
  const counts = new Map<ChartType, number>();
  metricIds.forEach((metricId) => {
    const { type } = getSeriesStyle(display, metricId);
    counts.set(type, (counts.get(type) ?? 0) + 1);
  });
  const sorted = [...counts.entries()].sort(
    (first, second) => second[1] - first[1]
  );

  return {
    isMixed: sorted.length > 1,
    type: sorted[0]?.[0] ?? display.type
  };
};
