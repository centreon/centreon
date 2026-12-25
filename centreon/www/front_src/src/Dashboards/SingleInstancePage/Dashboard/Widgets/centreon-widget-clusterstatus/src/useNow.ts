import { useEffect, useState } from 'react';

const minute = 60_000;

// The current time, in milliseconds, renewed every minute: a render reads it
// rather than the clock, so that what depends on it (a load of today told by
// its time, of another day by its date as well) follows the clock without
// any other render.
export const useNow = (): number => {
  const [now, setNow] = useState(() => Date.now());

  useEffect(() => {
    const timer = setInterval(() => setNow(Date.now()), minute);

    return (): void => clearInterval(timer);
  }, []);

  return now;
};
