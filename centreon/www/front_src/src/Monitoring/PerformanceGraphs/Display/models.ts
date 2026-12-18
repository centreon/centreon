/** How long one point of the chart lasts: 'auto' draws the data as stored, at the step of the RRD files. */
export type SamplingInterval =
  | 'auto'
  | '5m'
  | '15m'
  | '30m'
  | '1h'
  | '3h'
  | '6h'
  | '12h'
  | '1d'
  | '1w';

/** How the stored values of one interval are summed up into one point. */
export type SamplingAggregation = 'avg' | 'min' | 'max';

/** How one curve is drawn. */
export type SeriesType = 'line' | 'area' | 'bar' | 'stacked-bar';

/** How every curve is drawn by default; 'template' draws each one as its curve template says (line, area, stack). */
export type ChartType = 'template' | SeriesType;

/** How lines join their points: smooth, straight or in steps; ignored by bars. */
export type CurveShape = 'natural' | 'linear' | 'step';

/** A curve drawn differently from the rest of the chart, set from the display menu or by right-clicking its legend. */
export interface SeriesDisplay {
  curve: CurveShape;
  metricId: number;
  type: SeriesType;
}

/** How the chart is drawn, Grafana-like; saved with a graph and mapped as closely as possible to a dashboard widget. */
export interface GraphDisplay {
  aggregation: SamplingAggregation;
  /** The interval of the bar curves: Auto fits it to the period. */
  barInterval: SamplingInterval;
  curve: CurveShape;
  /** The interval of the lines and areas: Auto draws them as stored. */
  interval: SamplingInterval;
  series: Array<SeriesDisplay>;
  /** Off by default: thresholds far above the values would flatten the curves. */
  showThresholds: boolean;
  type: ChartType;
}

/** The chart as the curve templates and the stored data draw it; "Reset" comes back to it. */
export const defaultDisplay: GraphDisplay = {
  aggregation: 'avg',
  barInterval: 'auto',
  curve: 'natural',
  interval: 'auto',
  series: [],
  showThresholds: false,
  type: 'template'
};

/** The fixed intervals, finest first: getBarInterval relies on that order. */
export const fixedIntervals: Array<Exclude<SamplingInterval, 'auto'>> = [
  '5m',
  '15m',
  '30m',
  '1h',
  '3h',
  '6h',
  '12h',
  '1d',
  '1w'
];

export const intervalSeconds: Record<
  Exclude<SamplingInterval, 'auto'>,
  number
> = {
  '1d': 86_400,
  '1h': 3_600,
  '1w': 604_800,
  '3h': 10_800,
  '5m': 300,
  '6h': 21_600,
  '12h': 43_200,
  '15m': 900,
  '30m': 1_800
};

export const chartTypes: Array<ChartType> = [
  'template',
  'line',
  'area',
  'bar',
  'stacked-bar'
];

export const seriesTypes: Array<SeriesType> = [
  'line',
  'area',
  'bar',
  'stacked-bar'
];

export const curveShapes: Array<CurveShape> = ['natural', 'linear', 'step'];

export const aggregations: Array<SamplingAggregation> = ['avg', 'max', 'min'];
