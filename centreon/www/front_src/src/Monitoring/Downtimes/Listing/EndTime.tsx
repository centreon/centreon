import type { ComponentColumnProps } from '@centreon/ui';

import DateTime from '../../shared/Listing/DateTime';
import type { Downtime } from '../models';

// When the window closes; how far from now, and exactly when, on hover.
const EndTime = ({ row }: ComponentColumnProps): JSX.Element => (
  <DateTime date={(row as unknown as Downtime).endTime} variant="absolute" />
);

export default EndTime;
