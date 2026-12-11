/**
 * Converts /monitoring/performance/data into the LineChartData of @centreon/ui, the chart used by Resource Status and
 * dashboards, so that this page draws curves exactly as they do.
 */
import type { LineChartData, Metric, Thresholds } from '@centreon/ui';

import { isNil, uniq } from 'ramda';

import {
  type PerformanceData,
  type PerformanceDataMetric,
  toHostLabel
} from '../models';

/**
 * Curves without a colour from their curve template get one of these, in order.
 * Status colours (red, orange, green) are left out: on a chart they would read
 * as states.
 */
export const fallbackColors = [
  '#2E68AA',
  '#8E5CC4',
  '#1EBEB3',
  '#C46A2E',
  '#5B7083',
  '#D4489C',
  '#7A8F2C',
  '#3A9BDC',
  '#A0522D',
  '#6C5CE7'
];

/** The colour of the curve template, else a fallback picked by position so that each curve still differs. */
const lineColor = (metric: PerformanceDataMetric, index: number): string =>
  metric.ds_data.ds_color_line ?? fallbackColors[index % fallbackColors.length];

/** What the chart mixes, which decides how much each legend must say to tell its curve apart. */
interface LegendScope {
  metaServicesLabel: string;
  severalHosts: boolean;
  severalServices: boolean;
}

/** The legend of a curve: its metric, prefixed by its host and service only when the chart mixes several. */
const legendFor = (
  metric: PerformanceDataMetric,
  { severalHosts, severalServices, metaServicesLabel }: LegendScope
): string => {
  const prefix = [
    severalHosts ? toHostLabel(metric.host_name, metaServicesLabel) : undefined,
    severalServices ? metric.service_name : undefined
  ]
    .filter(Boolean)
    .join(' ');

  // Mixed with other hosts or services, the short metric name keeps the legend
  // readable; alone, the curve template's legend says more.
  return prefix ? `${prefix}: ${metric.metric}` : metric.legend;
};

/**
 * One series in the Metric shape of @centreon/ui: absent values become null, and `ds_invert` and `ds_order` become the
 * strings that model types them as. A curve without a template area colour is filled with its line colour.
 */
const toMetric =
  (scope: LegendScope) =>
  (metric: PerformanceDataMetric, index: number): Metric => {
    const color = lineColor(metric, index);

    return {
      average_value: metric.average_value ?? null,
      crit: metric.critical_high_threshold ?? null,
      critical_high_threshold: metric.critical_high_threshold ?? null,
      critical_low_threshold: metric.critical_low_threshold ?? null,
      data: metric.data,
      ds_data: {
        ds_color_area: metric.ds_data.ds_color_area ?? color,
        ds_color_line: color,
        ds_filled: metric.ds_data.ds_filled,
        ds_invert: metric.ds_data.ds_invert ? '1' : null,
        ds_legend: metric.ds_data.ds_legend ?? null,
        ds_order: isNil(metric.ds_data.ds_order)
          ? null
          : String(metric.ds_data.ds_order),
        ds_stack: metric.ds_data.ds_stack,
        ds_transparency: metric.ds_data.ds_transparency
      },
      host_name: metric.host_name,
      legend: legendFor(metric, scope),
      maximum_value: metric.maximum_value ?? null,
      metric: metric.metric,
      metric_id: metric.metric_id,
      minimum_value: metric.minimum_value ?? null,
      service_name: metric.service_name,
      unit: metric.unit,
      warning_high_threshold: metric.warning_high_threshold ?? null,
      warning_low_threshold: metric.warning_low_threshold ?? null
    };
  };

/**
 * The chart data of the page. `metaServicesLabel` is the translated name shown for the host of the meta services;
 * the title is left empty because the page draws its own header.
 */
export const toLineChartData = (
  data: PerformanceData,
  metaServicesLabel = 'Meta services'
): LineChartData => {
  const severalHosts =
    uniq(data.metrics.map(({ host_id }) => host_id)).length > 1;
  // The host already tells apart the same service on two hosts.
  const severalServices =
    uniq(data.metrics.map(({ service_name }) => service_name)).length > 1;

  return {
    global: { base: data.base, title: '' },
    metrics: data.metrics.map(
      toMetric({ metaServicesLabel, severalHosts, severalServices })
    ),
    times: data.times
  };
};

/** "host · service" when every curve comes from the same service; undefined otherwise. */
export const getChartTitle = (
  data: PerformanceData,
  metaServicesLabel = 'Meta services'
): string | undefined => {
  const services = uniq(
    data.metrics.map(
      ({ host_name, service_name }) =>
        `${toHostLabel(host_name, metaServicesLabel)} · ${service_name}`
    )
  );

  return services.length === 1 ? services[0] : undefined;
};

/**
 * The warning and critical lines of the chart, labelled with the given translations. Only for a single curve: with
 * several, the lines could not be told apart, and each metric has its own thresholds.
 */
export const getThresholds = (
  data: PerformanceData,
  labels: { critical: string; warning: string }
): Thresholds | undefined => {
  if (data.metrics.length !== 1) {
    return undefined;
  }
  const [metric] = data.metrics;
  const toLines = (
    label: string,
    values: Array<number | null | undefined>
  ): Thresholds['warning'] =>
    values
      .filter((value): value is number => !isNil(value))
      .map((value) => ({ label, value }));

  const warning = toLines(labels.warning, [
    metric.warning_high_threshold,
    metric.warning_low_threshold
  ]);
  const critical = toLines(labels.critical, [
    metric.critical_high_threshold,
    metric.critical_low_threshold
  ]);

  if (warning.length === 0 && critical.length === 0) {
    return undefined;
  }

  return { critical, enabled: true, warning };
};
