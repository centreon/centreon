import { forMetrics } from '../Display/display';
import type {
  ChartType,
  CurveShape,
  GraphDisplay,
  SamplingAggregation,
  SamplingInterval,
  SeriesType
} from '../Display/models';
import type { SavedGraph } from '../models';
import { type Period, resolveRelativePeriod } from '../period';

/** A saved graph as the API takes it. */
export interface SavedGraphPayload {
  custom_period: { end: string; start: string } | null;
  display: {
    aggregation: SamplingAggregation;
    bar_interval: SamplingInterval;
    curve: CurveShape;
    interval: SamplingInterval;
    series: Array<{ curve: CurveShape; metric_id: number; type: SeriesType }>;
    show_thresholds: boolean;
    type: ChartType;
  };
  metric_ids: Array<number>;
  name: string;
  time_period: string | null;
}

/**
 * Everything the chart on display is made of: its metrics in their order, its period, relative or a fixed range,
 * and how it is drawn, thresholds included.
 */
export const toSavedGraphPayload = ({
  name,
  metricIds,
  period,
  display
}: {
  display: GraphDisplay;
  metricIds: Array<number>;
  name: string;
  period: Period | null;
}): SavedGraphPayload => {
  const { series, barInterval, showThresholds, ...chart } = forMetrics(
    display,
    metricIds
  );
  const isRelative = Boolean(period?.id);

  return {
    custom_period:
      period && !isRelative ? { end: period.end, start: period.start } : null,
    display: {
      ...chart,
      bar_interval: barInterval,
      series: series.map(({ metricId, type, curve }) => ({
        curve,
        metric_id: metricId,
        type
      })),
      show_thresholds: showThresholds
    },
    metric_ids: metricIds,
    name,
    time_period: isRelative ? (period?.id ?? null) : null
  };
};

/** The period a saved graph opens on: its fixed range, else its relative period as of now. */
export const getSavedGraphPeriod = (
  { period }: Pick<SavedGraph, 'period'>,
  now: Date = new Date()
): Period =>
  period?.kind === 'range'
    ? { end: period.end, id: null, start: period.start }
    : resolveRelativePeriod(period?.id, now);
