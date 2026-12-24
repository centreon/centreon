import type { ReactElement } from 'react';

import { hardware } from './palette';

interface Props {
  height: number;
  width: number;
  x: number;
  y: number;
}

const step = 5;

// What a face shows where nothing is monitored.
const Vents = ({ height, width, x, y }: Props): ReactElement => (
  <g>
    {Array.from(
      { length: Math.floor(width / step) },
      (_, index) => x + index * step
    ).map((ventX) => (
      <rect
        fill={hardware.recess}
        height={height}
        key={ventX}
        rx={1}
        width={2.5}
        x={ventX}
        y={y}
      />
    ))}
  </g>
);

export default Vents;
