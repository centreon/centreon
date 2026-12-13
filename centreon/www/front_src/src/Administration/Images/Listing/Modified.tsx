import type { ComponentColumnProps } from '@centreon/ui';

import DateTime from '../../shared/Listing/DateTime';
import type { Image } from '../models';

// How long ago the file changed, exactly when on hover.
const Modified = ({ row }: ComponentColumnProps): JSX.Element => (
  <DateTime date={(row as unknown as Image).updatedAt} />
);

export default Modified;
