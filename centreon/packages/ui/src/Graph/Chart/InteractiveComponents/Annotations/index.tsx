import type { ScaleTime } from 'd3-scale';
import type { MutableRefObject } from 'react';

import DowntimeAnnotations from './Area/Downtime';
import AcknowledgementAnnotations from './Line/Acknowledgement';
import CommentAnnotations from './Line/Comments';
import type { TimelineEvent } from './models';
import useAnnotation from './useAnnotation';

export interface Props {
  data: Array<TimelineEvent>;
  // The offset of the plot in the chart, where the mouse position starts.
  graphMarginLeft: number;
  graphHeight: number;
  graphSvgRef: MutableRefObject<SVGSVGElement | null>;
  graphWidth: number;
  xScale: ScaleTime<number, number>;
}

const Annotations = ({
  xScale,
  data,
  graphMarginLeft,
  graphHeight,
  graphWidth,
  graphSvgRef
}: Props): JSX.Element => {
  const annotationHoveredId = useAnnotation({
    data,
    graphMarginLeft,
    graphSvgRef,
    graphWidth,
    xScale
  });

  const props = {
    annotationHoveredId,
    data,
    graphHeight,
    xScale
  };

  return (
    <g>
      <CommentAnnotations {...props} />
      <AcknowledgementAnnotations {...props} />
      <DowntimeAnnotations {...props} />
    </g>
  );
};

export default Annotations;
