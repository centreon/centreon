import { LoadingSkeleton as Skeleton } from '@centreon/ui';

import type { ReactElement } from 'react';

const LoadingSkeleton = (): ReactElement => (
  <div
    aria-busy
    className="flex flex-col gap-2"
    data-testid="cluster-status-loading"
  >
    <Skeleton height={20} variant="text" width="40%" />
    <Skeleton height={80} variant="rectangular" width="100%" />
    <Skeleton height={20} variant="text" width="40%" />
    <Skeleton height={80} variant="rectangular" width="100%" />
  </div>
);

export default LoadingSkeleton;
