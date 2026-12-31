import type { Theme } from '@mui/material';

import type { ChartName, MetricName } from '../models';
import {
  labelAverage,
  labelCommandBuffer,
  labelCritical,
  labelDown,
  labelHostCheckExecutionTime,
  labelHostCheckLatency,
  labelHostStatuses,
  labelHostsChecked,
  labelInUse,
  labelLast5Minutes,
  labelLast15Minutes,
  labelLastHour,
  labelLastMinute,
  labelMax,
  labelMaxUsed,
  labelMin,
  labelOk,
  labelServiceCheckExecutionTime,
  labelServiceCheckLatency,
  labelServiceStatuses,
  labelServicesChecked,
  labelTotalAvailable,
  labelUnknown,
  labelUnreachable,
  labelUp,
  labelWarning
} from '../translatedLabels';

export const charts: Record<ChartName, { label: string; unit: string }> = {
  command_buffer: { label: labelCommandBuffer, unit: '' },
  host_check_execution_time: { label: labelHostCheckExecutionTime, unit: 's' },
  host_check_latency: { label: labelHostCheckLatency, unit: 's' },
  host_statuses: { label: labelHostStatuses, unit: '' },
  hosts_checked: { label: labelHostsChecked, unit: '' },
  service_check_execution_time: {
    label: labelServiceCheckExecutionTime,
    unit: 's'
  },
  service_check_latency: { label: labelServiceCheckLatency, unit: 's' },
  service_statuses: { label: labelServiceStatuses, unit: '' },
  services_checked: { label: labelServicesChecked, unit: '' }
};

export const metricLabels: Record<MetricName, string> = {
  average: labelAverage,
  critical: labelCritical,
  down: labelDown,
  in_use: labelInUse,
  last_5_minutes: labelLast5Minutes,
  last_15_minutes: labelLast15Minutes,
  last_hour: labelLastHour,
  last_minute: labelLastMinute,
  max: labelMax,
  max_used: labelMaxUsed,
  min: labelMin,
  ok: labelOk,
  total_available: labelTotalAvailable,
  unknown: labelUnknown,
  unreachable: labelUnreachable,
  up: labelUp,
  warning: labelWarning
};

export const getMetricColor = ({
  name,
  theme: { palette }
}: {
  name: MetricName;
  theme: Theme;
}): string => {
  const colors: Record<MetricName, string> = {
    average: palette.info.main,
    critical: palette.error.main,
    down: palette.error.main,
    in_use: palette.success.main,
    last_5_minutes: palette.success.main,
    last_15_minutes: palette.warning.main,
    last_hour: palette.error.main,
    last_minute: palette.info.main,
    max: palette.error.main,
    max_used: palette.warning.main,
    min: palette.success.main,
    ok: palette.success.main,
    total_available: palette.info.main,
    unknown: palette.text.disabled,
    unreachable: palette.text.disabled,
    up: palette.success.main,
    warning: palette.warning.main
  };

  return colors[name];
};
