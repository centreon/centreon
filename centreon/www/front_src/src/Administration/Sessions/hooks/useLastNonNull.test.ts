import { renderHook } from '@testing-library/react';

import { useLastNonNull } from './useLastNonNull';

describe('useLastNonNull', () => {
  it('gives null until a value comes', () => {
    const { result } = renderHook(() => useLastNonNull<string>(null));

    expect(result.current).toBeNull();
  });

  it('gives the value, then keeps the last one once it becomes null', () => {
    const { rerender, result } = renderHook(
      ({ value }: { value: string | null }) => useLastNonNull(value),
      { initialProps: { value: 'jane' as string | null } }
    );

    expect(result.current).toBe('jane');

    rerender({ value: null });
    expect(result.current).toBe('jane');

    rerender({ value: 'john' });
    expect(result.current).toBe('john');

    rerender({ value: null });
    expect(result.current).toBe('john');
  });
});
