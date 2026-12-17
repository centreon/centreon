import type { ComponentColumnProps } from '@centreon/ui';

import DateTime from '../../shared/Listing/DateTime';
import type { Downtime } from '../models';

// How long ago the downtime was scheduled, exactly when on hover.
const EntryTime = ({ row }: ComponentColumnProps): JSX.Element => (
  <DateTime date={(row as unknown as Downtime).entryTime} variant="relative" />
);

export default EntryTime;
