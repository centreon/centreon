import type { ReactElement } from 'react';

import type { AvailabilityStatus } from '../models';
import { statusClasses } from './statusClasses';

// The colour of a status, as a legend: its name always goes with it.
const StatusDot = ({
  status
}: {
  status: AvailabilityStatus;
}): ReactElement => (
  <span
    aria-hidden
    className={`h-3 w-3 shrink-0 rounded-xs ${statusClasses[status].background}`}
  />
);

export default StatusDot;
