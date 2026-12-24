import { useMediaQuery } from '@mui/material';

import { useEffect, useRef, useState } from 'react';

const duration = 1200;

// Goes from the last value to the new one like a counter, except for those who
// asked their system for less motion.
export const useRollingNumber = (value: number | null): number | null => {
  const isMotionReduced = useMediaQuery('(prefers-reduced-motion: reduce)');
  const [shown, setShown] = useState(value);
  const last = useRef(value);

  useEffect(() => {
    const show = (newValue: number | null): void => {
      last.current = newValue;
      setShown(newValue);
    };
    const from = last.current;
    if (from === null || value === null || from === value || isMotionReduced) {
      show(value);

      return undefined;
    }

    const start = performance.now();
    const step = (now: number): void => {
      const progress = Math.max(0, Math.min(1, (now - start) / duration));
      const eased = 1 - (1 - progress) ** 3;
      show(progress === 1 ? value : from + (value - from) * eased);
      if (progress < 1) {
        frame = requestAnimationFrame(step);
      }
    };
    let frame = requestAnimationFrame(step);

    return () => cancelAnimationFrame(frame);
  }, [value, isMotionReduced]);

  return shown;
};
