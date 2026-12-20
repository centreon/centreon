import { act, renderHook } from '@testing-library/react-hooks';

import useIsInView, { preloadMargin } from './useIsInView';

type Deliver = (
  entries: Array<Pick<IntersectionObserverEntry, 'isIntersecting'>>
) => void;

/** What the last observer created was given: its callback, to deliver entries, and its options. */
let observer: { deliver: Deliver; options?: IntersectionObserverInit } = {
  deliver: () => undefined
};

/** Delivers entries only when the test says so, as a browser delivers those queued since its last rendering. */
class StubIntersectionObserver {
  constructor(deliver: Deliver, options?: IntersectionObserverInit) {
    observer = { deliver, options };
  }

  disconnect(): void {}

  observe(): void {}
}

const { IntersectionObserver: original } = window;

describe('useIsInView', () => {
  beforeEach(() => {
    window.IntersectionObserver =
      StubIntersectionObserver as unknown as typeof IntersectionObserver;
  });

  afterEach(() => {
    window.IntersectionObserver = original;
  });

  it('follows the last of the entries delivered in one batch', () => {
    const element = document.createElement('div');
    const root = document.createElement('div');
    const { result } = renderHook(() => useIsInView({ element, root }));
    expect(observer.options).toEqual({ root, rootMargin: preloadMargin });

    // came into view, then left it before the observer was called back
    act(() => {
      observer.deliver([{ isIntersecting: true }, { isIntersecting: false }]);
    });
    expect(result.current).toBe(false);

    act(() => {
      observer.deliver([{ isIntersecting: false }, { isIntersecting: true }]);
    });
    expect(result.current).toBe(true);
  });
});
