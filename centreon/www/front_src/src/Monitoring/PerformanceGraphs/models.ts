/**
 * Domain types of the Performance graphs page and the limits it shares with the API. Picker items are camelCased by
 * their decoders; chart series keep the snake_case of /monitoring/performance/data because they are handed to the
 * LineChart of @centreon/ui, which expects that shape.
 */
import type { GraphDisplay } from './Display/models';

/** A host listed by the picker: only hosts with at least one metric the user may see. */
export interface PerformanceHost {
  id: number;
  name: string;
}

/**
 * One service on one host. `id` is the performance service id, unique to the host/service pair, which the API
 * filters metrics on; `serviceId` is the monitoring service id, which several hosts share when the service comes
 * from a host group.
 */
export interface PerformanceService {
  hostId: number;
  hostName: string;
  id: number;
  name: string;
  serviceId: number;
}

/**
 * A metric the user may draw, with the host and service it belongs to so that it can be labelled and grouped without
 * another request.
 */
export interface PerformanceMetric {
  hostId: number;
  hostName: string;
  id: number;
  name: string;
  performanceServiceId: number;
  serviceId: number;
  serviceName: string;
  unit: string;
}

/**
 * How the curve template draws a metric. The API leaves null fields out of the response, hence the optional
 * properties.
 */
export interface PerformanceDataSource {
  ds_color_area?: string | null;
  ds_color_line?: string | null;
  ds_filled: boolean;
  ds_invert: boolean;
  ds_legend?: string | null;
  ds_order?: number | null;
  ds_stack: boolean;
  ds_transparency: number;
}

/** One series of /monitoring/performance/data: values aligned on `PerformanceData.times`, plus legend statistics. */
export interface PerformanceDataMetric {
  average_value?: number | null;
  critical_high_threshold?: number | null;
  critical_low_threshold?: number | null;
  data: Array<number | null>;
  ds_data: PerformanceDataSource;
  host_id: number;
  host_name: string;
  last_value?: number | null;
  legend: string;
  maximum_value?: number | null;
  metric: string;
  metric_id: number;
  minimum_value?: number | null;
  service_id: number;
  service_name: string;
  unit: string;
  warning_high_threshold?: number | null;
  warning_low_threshold?: number | null;
}

/** The series of a chart over one period, all sharing the same time axis. */
export interface PerformanceData {
  /** The base of the unit prefixes (k, M, G…) on the Y axis, as the graph template sets it. */
  base: 1000 | 1024;
  /** Seconds between two points; null with fewer than two points. */
  step?: number | null;
  metrics: Array<PerformanceDataMetric>;
  /** ISO 8601 dates; with sampling, each one starts its interval. */
  times: Array<string>;
}

/** Kept in sync with TimeWindow::MAX_DAYS on the API: the longest period it draws, checked here to warn early. */
export const maxPeriodDays = 400;

/** Kept in sync with MetricCatalogCriteria::MAX_IDS_PER_FILTER on the API: the most metrics one chart may draw. */
export const maxSelectedMetrics = 300;

/** Above this many curves, the page suggests focusing on some. */
export const largeChartThreshold = 20;

/** How many items a picker list loads: the lists are not paginated, the search narrows them down instead. */
export const pickerPageSize = 100;

/**
 * The period a graph was saved with. A relative period (`id` of `relativePeriods`) is resolved again each time the
 * graph opens, so "Last 24 hours" always shows the last 24 hours; a range always shows the same dates. The API stores
 * one or the other (`time_period` or `custom_period`), never both.
 */
export type SavedGraphPeriod =
  | { id: string; kind: 'relative' }
  | { end: string; kind: 'range'; start: string };

/** A graph the user saved, as /monitoring/performance/saved_graphs returns it. */
export interface SavedGraph {
  /** How the chart is drawn; null when the graph was saved without one. */
  display: GraphDisplay | null;
  id: number;
  metricIds: Array<number>;
  name: string;
  /** Null when saved with neither: the graph opens on the default period. */
  period: SavedGraphPeriod | null;
}

export type ServiceStatusName = 'ok' | 'warning' | 'critical' | 'unknown';

/** A span of time a service stayed in one hard state; ISO 8601 bounds. */
export interface StatusSegment {
  end: string;
  start: string;
  status: ServiceStatusName;
}

/** The hard states of one service over the chart period. */
export interface ServiceStatusHistory {
  hostName: string;
  performanceServiceId: number;
  segments: Array<StatusSegment>;
  serviceName: string;
}

/** The technical host every meta service is attached to in the metric catalog. */
export const metaServicesHostName = '_Module_Meta';

/**
 * The host name to show: `_Module_Meta` means nothing to users, so it is replaced with the translated "Meta services"
 * label, passed in by the caller because this module has no access to i18n.
 */
export const toHostLabel = (
  hostName: string,
  metaServicesLabel: string
): string => (hostName === metaServicesHostName ? metaServicesLabel : hostName);
