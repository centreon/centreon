import { renderHook, waitFor } from '@testing-library/react';

import { useRollingNumber } from './useRollingNumber';

describe('useRollingNumber: ', () => {
  it('goes from the last value to the new one', async () => {
    const seen: Array<number | null> = [];
    const { rerender, result } = renderHook(
      ({ value }) => {
        const shown = useRollingNumber(value);
        seen.push(shown);

        return shown;
      },
      { initialProps: { value: 100 as number | null } }
    );
    expect(result.current).toBe(100);

    rerender({ value: 200 });

    await waitFor(() => expect(result.current).toBe(200), { timeout: 3000 });
    const between = seen.filter(
      (value) => value !== null && value > 100 && value < 200
    );
    expect(between.length).toBeGreaterThan(5);
    expect(between).toEqual(
      [...between].sort((first, second) => Number(first) - Number(second))
    );
  });

  it('shows at once what is not a change of number', () => {
    const { rerender, result } = renderHook(
      ({ value }) => useRollingNumber(value),
      { initialProps: { value: null as number | null } }
    );

    rerender({ value: 5 });
    expect(result.current).toBe(5);
    rerender({ value: null });
    expect(result.current).toBeNull();
  });
});
