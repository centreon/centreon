import { useCallback, useLayoutEffect, useMemo, useState } from 'react';

import {
  type ClusterLayout,
  type ClusterShape,
  getClusterLayout,
  squareSizes
} from './layout';

interface Size {
  height: number;
  width: number;
}

const smallestSquare = squareSizes[squareSizes.length - 1];

// Lays the clusters out to fill the element they are rendered in: measured
// on every resize, then stepped down while the cards overflow it, since the
// estimate cannot know how the text wraps.
export const useClusterLayout = (
  clusters: Array<ClusterShape>
): ClusterLayout & {
  // More cards below the visible part: the grid scrolls.
  hasHiddenBelow: boolean;
  onScroll: () => void;
  ref: (element: HTMLDivElement | null) => void;
} => {
  const [element, setElement] = useState<HTMLDivElement | null>(null);
  const [size, setSize] = useState<Size>({ height: 0, width: 0 });
  const [hasHiddenBelow, setHasHiddenBelow] = useState(false);

  const checkHiddenBelow = useCallback((): void => {
    if (!element) {
      return;
    }

    setHasHiddenBelow(
      element.scrollTop + element.clientHeight < element.scrollHeight - 1
    );
  }, [element]);

  useLayoutEffect(() => {
    if (!element) {
      return undefined;
    }

    // Its outer size: a scrollbar coming or going must not start the layout
    // again, or the two would chase each other.
    const measure = (): void => {
      const { offsetHeight: height, offsetWidth: width } = element;
      setSize((previous) =>
        previous.height === height && previous.width === width
          ? previous
          : { height, width }
      );
    };

    measure();

    if (typeof ResizeObserver === 'undefined') {
      return undefined;
    }

    const observer = new ResizeObserver(measure);
    observer.observe(element);

    return () => observer.disconnect();
  }, [element]);

  // A new size or other clusters start again from the estimate.
  const key = [
    size.width,
    size.height,
    ...clusters.map(
      ({ hasMoreHosts, hasStoppedPollerLine, squareCount }) =>
        `${squareCount}${hasMoreHosts ? '+' : ''}${hasStoppedPollerLine ? '!' : ''}`
    )
  ].join(':');
  const [steps, setSteps] = useState({ key, shrink: 0 });
  const shrink = steps.key === key ? steps.shrink : 0;

  const layout = useMemo(
    () => getClusterLayout({ clusters, ...size, shrink }),
    // the key holds the clusters' shape and the size
    [key, shrink]
  );

  useLayoutEffect(() => {
    if (
      element &&
      size.height > 0 &&
      element.scrollHeight > element.clientHeight + 1 &&
      layout.squareSize > smallestSquare
    ) {
      setSteps({ key, shrink: shrink + 1 });

      return;
    }

    checkHiddenBelow();
  });

  return {
    ...layout,
    hasHiddenBelow,
    onScroll: checkHiddenBelow,
    ref: setElement
  };
};
