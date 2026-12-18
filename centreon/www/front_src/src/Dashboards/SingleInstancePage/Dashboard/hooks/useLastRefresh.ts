import { useLocaleDateTimeFormat } from '@centreon/ui';

import { equals } from 'ramda';
import { useRef, useSyncExternalStore } from 'react';

import { getClockTime, subscribeToClock } from './sharedClock';

interface UseLastRefreshState {
  labelLastRefresh: string;
}

// Time since the last fetch, as "15s" or "2m". The component only renders
// again when the label changes, not at every tick of the shared clock.
export const useLastRefresh = (isFetching: number): UseLastRefreshState => {
  const previousIsFetchingRef = useRef<number | null>(null);
  const lastRefreshDateRef = useRef<number>(Date.now());
  const { toHumanizedDuration } = useLocaleDateTimeFormat();

  const hasFetchStateChanged = !equals(
    isFetching,
    previousIsFetchingRef.current
  );

  if (isFetching && hasFetchStateChanged) {
    lastRefreshDateRef.current = Date.now();
  }

  previousIsFetchingRef.current = isFetching;

  const getLabel = (): string => {
    // The clock may be up to a tick behind the last fetch.
    const elapsedSeconds = Math.max(
      0,
      Math.floor((getClockTime() - lastRefreshDateRef.current) / 1_000)
    );

    return toHumanizedDuration(elapsedSeconds, 1);
  };

  const labelLastRefresh = useSyncExternalStore(subscribeToClock, getLabel);

  return { labelLastRefresh };
};
