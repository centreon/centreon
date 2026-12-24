import { useCallback, useState } from 'react';

import type { Period } from '../models';

interface PeriodState {
  // null until the period selector gives one
  period: Period | null;
  // moves a period that goes up to now, and tells whether it did
  moveToNow: () => boolean;
  select: (period: Period) => void;
}

// how old the end of a period may be when it is selected, to go up to now
const toleranceInMilliseconds = 60_000;

const toDate = (time: number): string =>
  `${new Date(time).toISOString().slice(0, 19)}Z`;

// The period to show. One that goes up to now follows the time as the page
// refreshes; one in the past does not move.
export const usePeriod = (): PeriodState => {
  const [state, setState] = useState<(Period & { isLive: boolean }) | null>(
    null
  );

  const select = useCallback(({ end, start }: Period): void => {
    const endTime = new Date(end).getTime();
    setState({
      end: toDate(endTime),
      isLive: endTime > Date.now() - toleranceInMilliseconds,
      start: toDate(new Date(start).getTime())
    });
  }, []);

  const moveToNow = (): boolean => {
    if (!state?.isLive) {
      return false;
    }
    const now = Date.now();
    const duration =
      new Date(state.end).getTime() - new Date(state.start).getTime();
    setState({ ...state, end: toDate(now), start: toDate(now - duration) });

    return true;
  };

  return { moveToNow, period: state, select };
};
