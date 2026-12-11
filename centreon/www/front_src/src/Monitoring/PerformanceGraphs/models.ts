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

export interface PerformanceDataSource {
  ds_color_area: string | null;
  ds_color_line: string | null;
  ds_filled: boolean;
  ds_invert: boolean;
  ds_legend: string | null;
  ds_order: number | null;
  ds_stack: boolean;
  ds_transparency: number;
}

export interface PerformanceDataMetric {
  average_value: number | null;
  critical_high_threshold: number | null;
  critical_low_threshold: number | null;
  data: Array<number | null>;
  ds_data: PerformanceDataSource;
  host_id: number;
  host_name: string;
  last_value: number | null;
  legend: string;
  maximum_value: number | null;
  metric: string;
  metric_id: number;
  minimum_value: number | null;
  service_id: number;
  service_name: string;
  unit: string;
  warning_high_threshold: number | null;
  warning_low_threshold: number | null;
}

export interface PerformanceData {
  base: number;
  /** Seconds between two points; null with fewer than two points. */
  step?: number | null;
  metrics: Array<PerformanceDataMetric>;
  times: Array<string>;
}

/** Kept in sync with MetricCatalogCriteria::MAX_IDS_PER_FILTER on the API. */
export const maxSelectedMetrics = 300;

/** Above this many curves, the page suggests focusing on some. */
export const largeChartThreshold = 20;

/** How many items a picker list loads; the search narrows the rest down. */
export const pickerPageSize = 100;

/** A graph the user saved, as /monitoring/performance/saved_graphs returns it. */
export interface SavedGraph {
  /** The fixed range of a graph saved on a custom or zoomed period; null for a relative period. */
  customPeriod: { end: string; start: string } | null;
  /** How the chart is drawn; null for a graph saved before styles existed. */
  display: GraphDisplay | null;
  id: number;
  metricIds: Array<number>;
  name: string;
  timePeriod: string | null;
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
