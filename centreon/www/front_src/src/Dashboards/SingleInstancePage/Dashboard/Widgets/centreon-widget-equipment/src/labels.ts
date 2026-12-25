import type { Condition } from './models';
import {
  labelAcknowledged,
  labelCritical,
  labelInDowntime,
  labelOk,
  labelPending,
  labelUnknown,
  labelWarning
} from './translatedLabels';

export const conditionLabels: Record<Condition, string> = {
  acknowledged: labelAcknowledged,
  critical: labelCritical,
  downtime: labelInDowntime,
  ok: labelOk,
  pending: labelPending,
  unknown: labelUnknown,
  warning: labelWarning
};
