import { Skeleton } from '@mui/material';

import { useAtomValue } from 'jotai';
import type { ReactElement } from 'react';

import { hostGraphsColumnsAtom } from '../atoms';

const placeholders = ['first', 'second', 'third', 'fourth'];

/** While the graphs of the host are listed: the toolbar and two rows of graphs, in the columns chosen. */
const HostGraphsLoading = (): ReactElement => {
  const columns = useAtomValue(hostGraphsColumnsAtom);

  return (
    <div className="flex flex-col gap-4">
      <Skeleton className="h-8 w-96" variant="rectangular" />
      <div
        className={`grid gap-4 ${columns === 2 ? 'grid-cols-2' : 'grid-cols-1'}`}
      >
        {placeholders.slice(0, columns * 2).map((placeholder) => (
          <Skeleton className="h-80" key={placeholder} variant="rectangular" />
        ))}
      </div>
    </div>
  );
};

export default HostGraphsLoading;
