import type { ComponentColumnProps } from '@centreon/ui';

import type { Image } from '../models';
import DateTime from './DateTime';

// How long ago the file changed, exactly when on hover.
const Modified = ({ row }: ComponentColumnProps): JSX.Element => (
  <DateTime date={(row as unknown as Image).updatedAt} />
);

export default Modified;
