import type { ComponentColumnProps } from '@centreon/ui';

import DateTime from '../../shared/Listing/DateTime';
import type { Downtime } from '../models';

// When the window opens; how far from now, and exactly when, on hover.
const StartTime = ({ row }: ComponentColumnProps): JSX.Element => (
  <DateTime date={(row as unknown as Downtime).startTime} variant="absolute" />
);

export default StartTime;
