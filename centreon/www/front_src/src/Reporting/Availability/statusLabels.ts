import type { AvailabilityStatus } from './models';
import {
  labelCritical,
  labelDown,
  labelDowntime,
  labelOk,
  labelUndetermined,
  labelUnknown,
  labelUnreachable,
  labelUp,
  labelWarning
} from './translatedLabels';

export const statusLabels: Record<AvailabilityStatus, string> = {
  critical: labelCritical,
  down: labelDown,
  downtime: labelDowntime,
  ok: labelOk,
  undetermined: labelUndetermined,
  unknown: labelUnknown,
  unreachable: labelUnreachable,
  up: labelUp,
  warning: labelWarning
};
