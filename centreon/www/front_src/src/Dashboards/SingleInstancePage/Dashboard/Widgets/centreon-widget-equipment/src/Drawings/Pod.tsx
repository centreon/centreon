import type { ReactElement } from 'react';

import type { Equipment } from '../models';
import { conditionColors, hardware } from './palette';

const getHexagon = (x: number, y: number, radius: number): string =>
  Array.from({ length: 6 }, (_, corner) => {
    const angle = (Math.PI / 3) * corner - Math.PI / 2;

    return `${(x + radius * Math.cos(angle)).toFixed(1)},${(y + radius * Math.sin(angle)).toFixed(1)}`;
  }).join(' ');

const width = 280;
const height = 92;
const maxCells = 60;

interface Layout {
  columns: number;
  radius: number;
  rows: number;
}

// The largest cells that fit, in staggered rows.
const getLayout = (count: number): Layout => {
  for (let rows = 1; rows <= 6; rows += 1) {
    const radius = Math.min(76 / (1.5 * (rows - 1) + 2), 22);
    const columns = Math.floor(252 / (radius * Math.sqrt(3)) - 0.5);

    if (rows * columns >= count) {
      return { columns, radius, rows };
    }
  }

  return { columns: 14, radius: 8, rows: 6 };
};

const Pod = ({
  equipment: { condition, parts }
}: {
  equipment: Equipment;
}): ReactElement => {
  const containers = parts.containers.slice(0, maxCells);
  const { columns, radius, rows } = getLayout(containers.length);
  const cellWidth = radius * Math.sqrt(3);
  const usedColumns = Math.min(columns, Math.ceil(containers.length / rows));
  const left =
    (width - (usedColumns + (rows > 1 ? 0.5 : 0)) * cellWidth) / 2 +
    cellWidth / 2 +
    4;
  const top = (height - radius * (1.5 * (rows - 1) + 2)) / 2 + radius;

  return (
    <svg
      aria-hidden
      className="block h-auto w-full"
      viewBox={`0 0 ${width} ${height}`}
    >
      <rect
        fill={hardware.body}
        height={height - 1}
        rx={8}
        stroke={hardware.edge}
        width={width - 1}
        x={0.5}
        y={0.5}
      />
      <rect
        data-testid="state-light"
        fill={conditionColors[condition]}
        height={height - 16}
        rx={2}
        width={4}
        x={7}
        y={8}
      />
      {containers.length === 0 && (
        <g>
          <polygon
            fill="none"
            points={getHexagon(width / 2, height / 2, 36)}
            stroke={conditionColors[condition]}
            strokeLinejoin="round"
            strokeWidth={5}
          />
          <polygon
            fill={conditionColors[condition]}
            points={getHexagon(width / 2, height / 2, 16)}
          />
        </g>
      )}
      {containers.map((container, index) => {
        const row = Math.floor(index / usedColumns);

        return (
          <polygon
            data-condition={container.condition}
            data-testid="container"
            fill={conditionColors[container.condition]}
            key={container.label}
            points={getHexagon(
              left +
                (index % usedColumns) * cellWidth +
                (row % 2 ? cellWidth / 2 : 0),
              top + row * radius * 1.5,
              radius - 1.2
            )}
          />
        );
      })}
    </svg>
  );
};

export default Pod;
