import type { ReactElement } from 'react';

import type { Part } from '../models';
import { conditionColors, getLevelColor, hardware } from './palette';
import Vents from './Vents';

interface Props {
  height: number;
  maxDisks?: number;
  parts: Array<Part>;
  width: number;
  x: number;
  y: number;
}

const gap = 3;
const maxDiskWidth = 24;

// Each disk is filled up to its real use. The ones left out are the last ones
// without a problem.
const Disks = ({
  height,
  maxDisks = 8,
  parts,
  width,
  x,
  y
}: Props): ReactElement => {
  if (parts.length === 0) {
    return <Vents height={height} width={width} x={x} y={y} />;
  }

  const shown =
    parts.length <= maxDisks
      ? parts
      : [
          ...parts.filter(({ condition }) => condition !== 'ok'),
          ...parts.filter(({ condition }) => condition === 'ok')
        ].slice(0, maxDisks);
  const diskWidth = Math.min(width / shown.length - gap, maxDiskWidth);
  const slot = height - 12;

  return (
    <g>
      {shown.map(({ condition, label, usage = 0 }, index) => {
        const diskX = x + index * (diskWidth + gap);

        return (
          <g data-condition={condition} data-testid="disk" key={label}>
            <rect
              fill={hardware.recess}
              height={height}
              rx={2}
              width={diskWidth}
              x={diskX}
              y={y}
            />
            <rect
              fill={hardware.empty}
              height={slot}
              rx={1}
              width={diskWidth - 5}
              x={diskX + 2.5}
              y={y + 2.5}
            />
            <rect
              fill={getLevelColor(condition)}
              height={(slot * usage) / 100}
              rx={1}
              width={diskWidth - 5}
              x={diskX + 2.5}
              y={y + 2.5 + slot * (1 - usage / 100)}
            />
            <circle
              cx={diskX + diskWidth / 2}
              cy={y + height - 5}
              fill={conditionColors[condition]}
              r={2}
            />
          </g>
        );
      })}
    </g>
  );
};

export default Disks;
