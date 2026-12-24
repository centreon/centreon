import type { Condition, Metric, MonitoredResource, Severity } from './models';

const ranks: Record<Condition, number> = {
  acknowledged: 3,
  critical: 6,
  downtime: 2,
  ok: 0,
  pending: 1,
  unknown: 4,
  warning: 5
};

export const isProblem = (severity: Severity): boolean =>
  severity !== 'ok' && severity !== 'pending';

export const compareConditions = (a: Condition, b: Condition): number =>
  ranks[b] - ranks[a];

export const getCondition = ({
  isAcknowledged,
  isInDowntime,
  status
}: MonitoredResource): Condition => {
  if (!isProblem(status)) {
    return status;
  }
  if (isInDowntime) {
    return 'downtime';
  }

  return isAcknowledged ? 'acknowledged' : status;
};

export const getWorstCondition = (conditions: Array<Condition>): Condition =>
  [...conditions].sort(compareConditions)[0] ?? 'pending';

export const getMetricSeverity = ({
  criticalHighThreshold,
  currentValue,
  warningHighThreshold
}: Metric): Severity => {
  if (currentValue === null) {
    return 'ok';
  }
  if (criticalHighThreshold !== null && currentValue > criticalHighThreshold) {
    return 'critical';
  }

  return warningHighThreshold !== null && currentValue > warningHighThreshold
    ? 'warning'
    : 'ok';
};
