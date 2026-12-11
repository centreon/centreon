import type { GraphDisplay } from './Display/models';

export interface PerformanceHost {
  id: number;
  name: string;
}

/**
 * One service on one host. `id` identifies the pair; `serviceId` is the
 * monitoring id, shared by the hosts of a host group.
 */
export interface PerformanceService {
  hostId: number;
  hostName: string;
  id: number;
  name: string;
  serviceId: number;
}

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

/** The API leaves out the fields that are null: they are optional here. */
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

export interface PerformanceData {
  base: 1000 | 1024;
  /** Seconds between two points; null with fewer than two points. */
  step?: number | null;
  metrics: Array<PerformanceDataMetric>;
  times: Array<string>;
}

/** Kept in sync with TimeWindow::MAX_DAYS on the API: the longest period it draws. */
export const maxPeriodDays = 400;

/** Kept in sync with MetricCatalogCriteria::MAX_IDS_PER_FILTER on the API. */
export const maxSelectedMetrics = 300;

/** Above this many curves, the page suggests focusing on some. */
export const largeChartThreshold = 20;

/** How many items a picker list loads; the search narrows the rest down. */
export const pickerPageSize = 100;

/** The period a graph was saved on: a relative period, as of the moment it opens, or a fixed range. */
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
  /** Null: the default period. */
  period: SavedGraphPeriod | null;
}

export type ServiceStatusName = 'ok' | 'warning' | 'critical' | 'unknown';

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

/** The host the meta services belong to, as the catalog names it. */
export const metaServicesHostName = '_Module_Meta';

/** A host as shown to the user: the host of the meta services is named for what it holds. */
export const toHostLabel = (
  hostName: string,
  metaServicesLabel: string
): string => (hostName === metaServicesHostName ? metaServicesLabel : hostName);
