import { useAtomValue, useSetAtom } from 'jotai';
import { useEffect } from 'react';

import { mousePositionAtom } from '../interactionWithGraphAtoms';
import type { Props } from '.';
import {
  annotationHoveredAtom,
  changeAnnotationHoveredDerivedAtom
} from './annotationsAtoms';

const useAnnotation = ({
  graphMarginLeft,
  graphWidth,
  data,
  xScale
}: Omit<Props, 'graphHeight'>): number => {
  const [annotationHoveredId] = crypto.getRandomValues(new Uint16Array(1));

  const mousePosition = useAtomValue(mousePositionAtom);

  const setAnnotationHovered = useSetAtom(annotationHoveredAtom);
  const changeAnnotationHovered = useSetAtom(
    changeAnnotationHoveredDerivedAtom
  );

  useEffect(() => {
    if (!mousePosition) {
      return;
    }

    const mousePositionX = mousePosition[0] - graphMarginLeft;

    changeAnnotationHovered({
      annotationHoveredId,
      graphWidth,
      mouseX: mousePositionX,
      timeline: data,
      xScale
    });
  }, [
    mousePosition,
    annotationHoveredId,
    changeAnnotationHovered,
    data,
    graphMarginLeft,
    graphWidth,
    xScale
  ]);

  useEffect(() => {
    setAnnotationHovered(undefined);
  }, [setAnnotationHovered]);

  return annotationHoveredId;
};

export default useAnnotation;
