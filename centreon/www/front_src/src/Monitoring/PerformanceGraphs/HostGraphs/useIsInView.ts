import { useEffect, useState } from 'react';

/** How far below and above the visible area a graph starts loading, so that scrolling finds it drawn. */
const preloadMargin = '400px 0px';

/**
 * Whether the element is in the visible area of its scroll container, or close to it, kept up to date as the
 * container scrolls. The margin only reaches past the edges of the root it is given: with the viewport as root, an
 * element below the bottom of a scrolling container would be clipped by it and never be seen as close. The elements
 * are given rather than refs, so that observing starts once they are rendered.
 */
const useIsInView = ({
  element,
  root
}: {
  element: Element | null;
  /** The scroll container; null for the viewport. */
  root: Element | null;
}): boolean => {
  const [isInView, setIsInView] = useState(false);

  useEffect(() => {
    if (!element) {
      return undefined;
    }
    const observer = new IntersectionObserver(
      ([entry]) => setIsInView(entry.isIntersecting),
      { root, rootMargin: preloadMargin }
    );
    observer.observe(element);

    return (): void => observer.disconnect();
  }, [element, root]);

  return isInView;
};

export default useIsInView;
