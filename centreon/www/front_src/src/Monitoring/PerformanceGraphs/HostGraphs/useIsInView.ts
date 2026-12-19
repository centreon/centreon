import { useEffect, useState } from 'react';

/** How far below and above the viewport a graph starts loading, so that scrolling finds it drawn. */
const preloadMargin = '400px 0px';

/**
 * Whether the element is in the viewport, or close to it, kept up to date as the page scrolls. The element is given
 * rather than a ref, so that observing starts once it is rendered.
 */
const useIsInView = (element: Element | null): boolean => {
  const [isInView, setIsInView] = useState(false);

  useEffect(() => {
    if (!element) {
      return undefined;
    }
    const observer = new IntersectionObserver(
      ([entry]) => setIsInView(entry.isIntersecting),
      { rootMargin: preloadMargin }
    );
    observer.observe(element);

    return (): void => observer.disconnect();
  }, [element]);

  return isInView;
};

export default useIsInView;
