import type { ReactElement } from 'react';

import type { Part } from '../models';
import { conditionColors, hardware } from './palette';

interface Props {
  label: string;
  part?: Part;
  width: number;
  x: number;
  y: number;
}

const Gauge = ({ label, part, width, x, y }: Props): ReactElement | null => {
  if (part?.usage === undefined) {
    return null;
  }

  return (
    <g data-testid={`gauge-${label}`}>
      <text fill={hardware.label} fontSize={9} x={x} y={y + 8}>
        {label}
      </text>
      <text
        fill={hardware.text}
        fontSize={9}
        textAnchor="end"
        x={x + width}
        y={y + 8}
      >
        {Math.round(part.usage)}%
      </text>
      <rect
        fill={hardware.empty}
        height={5}
        rx={2.5}
        width={width}
        x={x}
        y={y + 12}
      />
      <rect
        fill={conditionColors[part.condition]}
        height={5}
        rx={2.5}
        width={(width * part.usage) / 100}
        x={x}
        y={y + 12}
      />
    </g>
  );
};

export default Gauge;
