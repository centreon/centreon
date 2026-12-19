import { Skeleton } from '@mui/material';

import type { ReactElement } from 'react';

/** While the graphs of the host are listed: the toolbar and the first graphs, as they will be laid out. */
const HostGraphsLoading = (): ReactElement => (
  <div className="flex flex-col gap-4">
    <Skeleton className="h-8 w-96" variant="rectangular" />
    {[0, 1].map((index) => (
      <Skeleton className="h-80" key={index} variant="rectangular" />
    ))}
  </div>
);

export default HostGraphsLoading;
