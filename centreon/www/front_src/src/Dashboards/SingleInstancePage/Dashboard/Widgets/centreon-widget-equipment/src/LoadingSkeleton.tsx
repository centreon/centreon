import { LoadingSkeleton as Skeleton } from '@centreon/ui';

import type { ReactElement } from 'react';

const LoadingSkeleton = (): ReactElement => (
  <div
    aria-busy
    className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))] gap-3"
    data-testid="equipment-loading"
  >
    {['first', 'second', 'third'].map((key) => (
      <Skeleton height={64} key={key} variant="rectangular" width="100%" />
    ))}
  </div>
);

export default LoadingSkeleton;
