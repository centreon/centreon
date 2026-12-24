import type { ReactElement } from 'react';

import { LoadingSkeleton } from '../../..';

const DataTableItemSkeleton = (): ReactElement => (
  <LoadingSkeleton className="h-62.5" />
);

export { DataTableItemSkeleton };
