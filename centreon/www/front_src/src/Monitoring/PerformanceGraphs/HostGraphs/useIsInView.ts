import { useEffect, useState } from 'react';

/** How far below and above the visible area a graph starts loading, so that scrolling finds it drawn. */
export const preloadMargin = '400px 0px';

/**
 * Whether the element is in, or near, the visible area of its scroll container. The container is the observer's root
 * because it would clip a margin set on the viewport. Takes elements rather than refs so that observing starts once
 * they are rendered.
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
    // entries queued for one element come oldest first: the last one is where it is now
    const observer = new IntersectionObserver(
      (entries) => setIsInView(entries[entries.length - 1].isIntersecting),
      { root, rootMargin: preloadMargin }
    );
    observer.observe(element);

    return (): void => observer.disconnect();
  }, [element, root]);

  return isInView;
};

export default useIsInView;
