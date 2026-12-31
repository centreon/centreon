import { act, renderHook } from '@testing-library/react';

import { useNow } from './useNow';

describe('useNow', () => {
  beforeEach(() => {
    jest.useFakeTimers();
    jest.setSystemTime(new Date('2026-12-19T23:59:30Z'));
  });

  afterEach(() => {
    jest.useRealTimers();
  });

  it('renews the current time every minute', () => {
    const { result } = renderHook(() => useNow());

    expect(result.current).toBe(new Date('2026-12-19T23:59:30Z').getTime());

    act(() => {
      jest.advanceTimersByTime(59_999);
    });
    expect(result.current).toBe(new Date('2026-12-19T23:59:30Z').getTime());

    act(() => {
      jest.advanceTimersByTime(1);
    });
    expect(result.current).toBe(new Date('2026-12-20T00:00:30Z').getTime());
  });
});
