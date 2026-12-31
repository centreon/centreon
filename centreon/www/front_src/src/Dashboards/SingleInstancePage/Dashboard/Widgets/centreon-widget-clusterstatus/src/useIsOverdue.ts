import { useEffect, useState } from 'react';

interface UseIsOverdueProps {
  // When the data shown was loaded, in milliseconds.
  loadedAt?: number;
  // In milliseconds; false when the data is refreshed by hand only.
  refreshInterval: number | false;
}

// A refresh that hangs never fails, so no request tells that the data is
// getting old: a timer of its own says it once the data is older than two
// refresh intervals. Data already old when the refreshes start (read from the
// cache, or the widget back in view) gets those two intervals from then.
export const useIsOverdue = ({
  loadedAt,
  refreshInterval
}: UseIsOverdueProps): boolean => {
  // The load found overdue, so that a newer load is not.
  const [overdueLoadedAt, setOverdueLoadedAt] = useState<number | undefined>();

  useEffect(() => {
    if (loadedAt === undefined || !refreshInterval) {
      return undefined;
    }

    const now = Date.now();
    // Past the deadline, not at it.
    const deadline = Math.max(loadedAt, now) + 2 * refreshInterval + 1;
    const timer = setTimeout(
      () => setOverdueLoadedAt(loadedAt),
      deadline - now
    );

    return (): void => clearTimeout(timer);
  }, [loadedAt, refreshInterval]);

  return (
    Boolean(refreshInterval) &&
    loadedAt !== undefined &&
    overdueLoadedAt === loadedAt
  );
};
