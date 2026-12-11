import { useEffect, useState } from 'react';

const searchDebounceMs = 300;

/** The value once it has not changed for `delay` ms, so that a search sends one request per pause in typing. */
const useDebouncedValue = <T>(value: T, delay = searchDebounceMs): T => {
  const [debouncedValue, setDebouncedValue] = useState(value);

  useEffect(() => {
    const timeout = setTimeout(() => setDebouncedValue(value), delay);

    return (): void => clearTimeout(timeout);
  }, [value, delay]);

  return debouncedValue;
};

export default useDebouncedValue;
