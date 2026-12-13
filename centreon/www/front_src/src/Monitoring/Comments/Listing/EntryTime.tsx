import type { ComponentColumnProps } from '@centreon/ui';

import DateTime from '../../shared/Listing/DateTime';
import type { Comment } from '../models';

// How long ago the comment was written, exactly when on hover.
const EntryTime = ({ row }: ComponentColumnProps): JSX.Element => (
  <DateTime date={(row as unknown as Comment).entryTime} variant="relative" />
);

export default EntryTime;
