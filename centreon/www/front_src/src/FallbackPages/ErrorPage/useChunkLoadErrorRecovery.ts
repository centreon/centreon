import { equals } from 'ramda';
import { useEffect, useState } from 'react';

import { isChunkLoadError, reloadAutomatically } from './chunkLoadError';

export type Recovery = 'error' | 'newVersion' | 'reloading';

// A chunk that cannot be loaded usually means a new version was deployed:
// reload the page once to get it. When the page was already reloaded
// automatically a moment ago, the user is told instead.
export const useChunkLoadErrorRecovery = (error: unknown): Recovery => {
  const [recovery, setRecovery] = useState<Recovery>(() =>
    isChunkLoadError(error) ? 'reloading' : 'error'
  );

  useEffect(() => {
    if (!equals(recovery, 'reloading') || reloadAutomatically()) {
      return;
    }

    setRecovery('newVersion');
  }, [recovery]);

  return recovery;
};
