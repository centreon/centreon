export const chartNames = [
  'host_check_latency',
  'service_check_latency',
  'host_check_execution_time',
  'service_check_execution_time',
  'hosts_checked',
  'services_checked',
  'host_statuses',
  'service_statuses',
  'command_buffer'
] as const;

export type ChartName = (typeof chartNames)[number];

export const metricNames = [
  'min',
  'max',
  'average',
  'last_minute',
  'last_5_minutes',
  'last_15_minutes',
  'last_hour',
  'up',
  'down',
  'unreachable',
  'ok',
  'warning',
  'critical',
  'unknown',
  'in_use',
  'max_used',
  'total_available'
] as const;

export type MetricName = (typeof metricNames)[number];

export interface EngineMetric {
  name: MetricName;
  // one for each time, null when nothing was measured
  values: Array<number | null>;
}

export interface EngineChart {
  metrics: Array<EngineMetric>;
  name: ChartName;
}

export interface EngineStatistics {
  charts: Array<EngineChart>;
  pollerId: number;
  pollerName: string;
  times: Array<string>;
}

export interface Period {
  end: string;
  start: string;
}
