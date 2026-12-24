import type { PropsWithChildren, ReactElement } from 'react';

import type { Condition } from '../models';
import { conditionColors, hardware } from './palette';

export const faceplateWidth = 280;

interface Props {
  condition: Condition;
  height: number;
}

// The front of a rack unit: its two ears, and a light with its state.
const Faceplate = ({
  children,
  condition,
  height
}: PropsWithChildren<Props>): ReactElement => (
  <svg
    aria-hidden
    className="block h-auto w-full"
    viewBox={`0 0 ${faceplateWidth} ${height}`}
  >
    <rect
      fill={hardware.body}
      height={height - 1}
      rx={4}
      stroke={hardware.edge}
      width={faceplateWidth - 1}
      x={0.5}
      y={0.5}
    />
    {[0.5, faceplateWidth - 12.5].map((x) => (
      <g key={x}>
        <rect
          fill={hardware.empty}
          height={height - 1}
          rx={3}
          width={12}
          x={x}
          y={0.5}
        />
        <circle cx={x + 6} cy={9} fill={hardware.recess} r={2} />
        <circle cx={x + 6} cy={height - 9} fill={hardware.recess} r={2} />
      </g>
    ))}
    <rect
      data-testid="state-light"
      fill={conditionColors[condition]}
      height={height - 10}
      rx={1.5}
      width={4}
      x={15}
      y={5}
    />
    {children}
  </svg>
);

export default Faceplate;
