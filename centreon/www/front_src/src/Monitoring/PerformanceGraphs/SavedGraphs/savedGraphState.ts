import { forMetrics } from '../Display/display';
import type { GraphDisplay } from '../Display/models';
import type { SavedGraph } from '../models';
import { type Period, resolveRelativePeriod } from '../period';

/** A saved graph as the API takes it. */
export interface SavedGraphPayload {
  custom_period: { end: string; start: string } | null;
  display: {
    aggregation: string;
    bar_interval: string;
    curve: string;
    interval: string;
    series: Array<{ curve: string; metric_id: number; type: string }>;
    show_thresholds: boolean;
    type: string;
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
  graph: Pick<SavedGraph, 'customPeriod' | 'timePeriod'>,
  now: Date = new Date()
): Period =>
  graph.customPeriod
    ? { end: graph.customPeriod.end, id: null, start: graph.customPeriod.start }
    : resolveRelativePeriod(graph.timePeriod, now);
