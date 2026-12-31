import { act, renderHook } from '@testing-library/react';

import { useIsOverdue } from './useIsOverdue';

const interval = 30_000;
const loadedAt = new Date('2026-12-20T10:00:00Z').getTime();

describe('useIsOverdue', () => {
  beforeEach(() => {
    jest.useFakeTimers();
    jest.setSystemTime(loadedAt);
  });

  afterEach(() => {
    jest.useRealTimers();
  });

  it('is overdue once the data is older than two refresh intervals', () => {
    const { result } = renderHook(() =>
      useIsOverdue({ loadedAt, refreshInterval: interval })
    );

    act(() => {
      jest.advanceTimersByTime(2 * interval);
    });
    expect(result.current).toBe(false);

    act(() => {
      jest.advanceTimersByTime(1);
    });
    expect(result.current).toBe(true);
  });

  it('is no longer overdue once newer data is loaded', () => {
    const { result, rerender } = renderHook(
      ({ at }: { at: number }) =>
        useIsOverdue({ loadedAt: at, refreshInterval: interval }),
      { initialProps: { at: loadedAt } }
    );

    act(() => {
      jest.advanceTimersByTime(3 * interval);
    });
    expect(result.current).toBe(true);

    rerender({ at: Date.now() });
    expect(result.current).toBe(false);

    act(() => {
      jest.advanceTimersByTime(2 * interval + 1);
    });
    expect(result.current).toBe(true);
  });

  it('gives data already old when the refreshes start two intervals from then', () => {
    const { result } = renderHook(() =>
      useIsOverdue({
        loadedAt: loadedAt - 10 * interval,
        refreshInterval: interval
      })
    );

    act(() => {
      jest.advanceTimersByTime(2 * interval);
    });
    expect(result.current).toBe(false);

    act(() => {
      jest.advanceTimersByTime(1);
    });
    expect(result.current).toBe(true);
  });

  it('is never overdue when refreshed by hand only', () => {
    const { result } = renderHook(() =>
      useIsOverdue({ loadedAt, refreshInterval: false })
    );

    act(() => {
      jest.advanceTimersByTime(24 * 60 * 60 * 1000);
    });
    expect(result.current).toBe(false);
  });

  it('is never overdue before a first load', () => {
    const { result } = renderHook(() =>
      useIsOverdue({ loadedAt: undefined, refreshInterval: interval })
    );

    act(() => {
      jest.advanceTimersByTime(3 * interval);
    });
    expect(result.current).toBe(false);
  });
});
