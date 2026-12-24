import type { ReactElement } from 'react';

import { getHealth, type Health } from '../health';
import type { MapLink } from '../models';
import { getCurve, type Point } from './curve';
import { dashes, strokes } from './strokes';

interface Props {
  from: Point;
  isDimmed: boolean;
  // not for those who asked their system for less motion
  isMoving: boolean;
  link: MapLink;
  to: Point;
}

const arrows: Record<Health, string> = {
  down: 'fill-error-main',
  established: 'fill-success-main',
  unknown: 'fill-text-disabled',
  waiting: 'fill-warning-main'
};

// The arrow tells the direction; the dashes move when data goes through.
const MapLinkLine = ({
  from,
  isDimmed,
  isMoving,
  link,
  to
}: Props): ReactElement => {
  const health = getHealth(link);
  const curve = getCurve(from, to);
  const isActive =
    isMoving && health === 'established' && (link.eventsPerSecond ?? 0) > 0;

  return (
    <g
      className={`transition-opacity ${isDimmed ? 'opacity-15' : ''}`}
      data-health={health}
    >
      <path
        className={strokes[health]}
        d={curve}
        fill="none"
        strokeDasharray={dashes[health]}
        strokeOpacity={isActive ? 0.35 : 1}
        strokeWidth={2}
      />
      {isActive && (
        <path
          className={strokes[health]}
          d={curve}
          fill="none"
          strokeDasharray="8 14"
          strokeLinecap="round"
          strokeWidth={3}
        >
          <animate
            attributeName="stroke-dashoffset"
            dur="1.2s"
            from="22"
            repeatCount="indefinite"
            to="0"
          />
        </path>
      )}
      <path
        className={arrows[health]}
        d={`M ${to.x} ${to.y - 6} L ${to.x + 10} ${to.y} L ${to.x} ${to.y + 6} Z`}
      />
    </g>
  );
};

export default MapLinkLine;
