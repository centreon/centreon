import type { ReactElement } from 'react';

import type { Part } from '../models';
import { conditionColors, hardware } from './palette';
import Vents from './Vents';

interface Props {
  height: number;
  maxPorts?: number;
  parts: Array<Part>;
  width: number;
  x: number;
  y: number;
}

const maxPortsInOneRow = 8;
const maxPortWidth = 22;
const gap = 2;
const moreWidth = 24;

// Numbered as on a switch: odd ports on the top row, even ports below.
const Ports = ({
  height,
  maxPorts = 48,
  parts,
  width,
  x,
  y
}: Props): ReactElement => {
  if (parts.length === 0) {
    return <Vents height={height} width={width} x={x} y={y} />;
  }

  const shown = parts.slice(0, maxPorts);
  const hidden = parts.length - shown.length;
  const rows = shown.length > maxPortsInOneRow ? 2 : 1;
  const columns = Math.ceil(shown.length / rows);
  const available = hidden > 0 ? width - moreWidth : width;
  const portWidth = Math.min(available / columns - gap, maxPortWidth);
  const portHeight = Math.min((height - gap * (rows - 1)) / rows, 18);
  const top = y + (height - portHeight * rows - gap * (rows - 1)) / 2;

  return (
    <g>
      {shown.map(({ condition, label }, index) => {
        const portX = x + Math.floor(index / rows) * (portWidth + gap);
        const row = index % rows;
        const portY = top + row * (portHeight + gap);

        return (
          <g data-condition={condition} data-testid="port" key={label}>
            <rect
              fill={conditionColors[condition]}
              height={portHeight}
              rx={1.5}
              width={portWidth}
              x={portX}
              y={portY}
            />
            <rect
              fill={hardware.recess}
              height={portHeight * 0.36}
              rx={0.5}
              width={portWidth * 0.5}
              x={portX + portWidth * 0.25}
              y={
                rows === 2 && row === 0
                  ? portY + portHeight * 0.16
                  : portY + portHeight * 0.48
              }
            />
          </g>
        );
      })}
      {hidden > 0 && (
        <text
          dominantBaseline="middle"
          fill={hardware.text}
          fontSize={10}
          textAnchor="end"
          x={x + width}
          y={y + height / 2}
        >
          +{hidden}
        </text>
      )}
    </g>
  );
};

export default Ports;
