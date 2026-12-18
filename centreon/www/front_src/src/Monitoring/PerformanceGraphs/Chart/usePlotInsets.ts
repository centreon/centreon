import { useEffect, useState } from 'react';

export interface PlotInsets {
  left: number;
  right: number;
}

/**
 * How far the plot area of the LineChart drawn in the container is from the container's left and right edges: the
 * width of the axes, which depends on the units and their values. The status bars under the chart are aligned on it,
 * so that a moment falls at the same place on both.
 *
 * Measured from the chart's bottom axis line, again whenever the container resizes or the chart redraws. The
 * container is given as an element rather than a ref: it is only drawn once metrics are selected, and the
 * measuring must start then.
 */
const usePlotInsets = (container: HTMLElement | null): PlotInsets => {
  const [insets, setInsets] = useState<PlotInsets>({ left: 0, right: 0 });

  useEffect(() => {
    if (!container) {
      return undefined;
    }

    const measure = (): void => {
      const axisLine = container.querySelector(
        '.visx-axis-bottom .visx-axis-line'
      );
      if (!axisLine) {
        return;
      }
      const box = container.getBoundingClientRect();
      const axis = axisLine.getBoundingClientRect();
      const next = {
        left: Math.max(0, Math.round(axis.left - box.left)),
        right: Math.max(0, Math.round(box.right - axis.right))
      };
      // the chart redraws on every hover: the state only changes when the axes do
      setInsets((current) =>
        current.left === next.left && current.right === next.right
          ? current
          : next
      );
    };

    let frame = 0;
    const scheduleMeasure = (): void => {
      cancelAnimationFrame(frame);
      frame = requestAnimationFrame(measure);
    };
    const resizes = new ResizeObserver(scheduleMeasure);
    const redraws = new MutationObserver(scheduleMeasure);
    resizes.observe(container);
    redraws.observe(container, { childList: true, subtree: true });
    scheduleMeasure();

    return (): void => {
      cancelAnimationFrame(frame);
      resizes.disconnect();
      redraws.disconnect();
    };
  }, [container]);

  return insets;
};

export default usePlotInsets;
