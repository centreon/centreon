import { useAtom } from 'jotai';
import { useEffect, useState } from 'react';

import { periodAtom } from './atoms';
import { getOpeningPeriod, type Range } from './period';

/**
 * Settles periodAtom once, when a page opens, as getOpeningPeriod says, and tells when it is settled: nothing should
 * be drawn before, or the charts would fetch a stale period first.
 */
const useOpeningPeriod = ({
  periodId,
  range
}: {
  periodId?: string | null;
  range: Range | null;
}): boolean => {
  const [period, setPeriod] = useAtom(periodAtom);
  const [isSettled, setIsSettled] = useState(false);

  useEffect(() => {
    setPeriod(getOpeningPeriod({ current: period, periodId, range }));
    setIsSettled(true);
  }, []);

  return isSettled;
};

export default useOpeningPeriod;
