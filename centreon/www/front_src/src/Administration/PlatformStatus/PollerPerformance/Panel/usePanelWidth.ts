import { type RefObject, useState } from 'react';

import useAvailableWidth from '../../../../Configuration/ConfigurationBase/Panel/useAvailableWidth';

interface PanelWidth {
  // whether the page has room for the panel beside the map, rather than over it
  isBeside: boolean;
  // of the page
  ref: RefObject<HTMLDivElement | null>;
  resize: (width: number) => void;
  width: number;
}

export const minPanelWidth = 560;
// the graphs show two by two
const maxDefaultWidth = 960;
// what the map needs to stay usable
const minMapWidth = 440;

export const usePanelWidth = (): PanelWidth => {
  const { availableWidth, ref } = useAvailableWidth();
  const [draggedWidth, setDraggedWidth] = useState<number | null>(null);
  const pageWidth = availableWidth ?? window.innerWidth;

  const preferredWidth =
    draggedWidth ??
    Math.min(maxDefaultWidth, Math.max(minPanelWidth, pageWidth * 0.45));
  const isBeside = pageWidth >= minPanelWidth + minMapWidth;

  return {
    isBeside,
    ref,
    resize: setDraggedWidth,
    width: Math.round(
      Math.min(preferredWidth, isBeside ? pageWidth - minMapWidth : pageWidth)
    )
  };
};
