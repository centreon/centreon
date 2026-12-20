import { useState } from 'react';

// The value, or the last value that was not null while it is null: a dialog
// closing keeps showing the user it was opened for until it has faded out.
export const useLastNonNull = <T>(value: T | null): T | null => {
  const [lastValue, setLastValue] = useState<T | null>(value);

  if (value !== null && value !== lastValue) {
    setLastValue(value);
  }

  return value ?? lastValue;
};
