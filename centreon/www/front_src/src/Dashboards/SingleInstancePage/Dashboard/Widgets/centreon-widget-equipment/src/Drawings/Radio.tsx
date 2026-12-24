import type { ReactElement } from 'react';

import type { Equipment } from '../models';
import { conditionColors, hardware } from './palette';

interface Props {
  equipment: Equipment;
}

const waves: Array<[number, number]> = [
  [16, 1],
  [27, 0.7],
  [38, 0.4]
];

// No waves from an equipment that is down.
const isSilent = ({ host }: Equipment): boolean =>
  host.status === 'critical' || host.status === 'unknown';

export const AccessPoint = ({ equipment }: Props): ReactElement => {
  const color = conditionColors[equipment.condition];

  return (
    <svg aria-hidden className="block h-auto w-full" viewBox="0 0 120 84">
      {!isSilent(equipment) &&
        waves.map(([radius, opacity]) => (
          <path
            d={`M${60 - radius} 55 A${radius} ${radius} 0 0 1 ${60 + radius} 55`}
            data-testid="wave"
            fill="none"
            key={radius}
            opacity={opacity}
            stroke={color}
            strokeLinecap="round"
            strokeWidth={5}
          />
        ))}
      <path
        d="M22 71 Q60 48 98 71 Z"
        fill="#f4f5f8"
        stroke={hardware.outline}
        strokeLinejoin="round"
        strokeWidth={1.5}
      />
      <rect fill={hardware.body} height={6} rx={3} width={82} x={19} y={70} />
      <circle
        cx={60}
        cy={65.5}
        data-testid="state-light"
        fill={color}
        r={2.6}
      />
    </svg>
  );
};

export const Antenna = ({ equipment }: Props): ReactElement => {
  const color = conditionColors[equipment.condition];

  return (
    <svg aria-hidden className="block h-auto w-full" viewBox="0 0 120 84">
      {!isSilent(equipment) &&
        waves.map(([radius, opacity]) => (
          <g
            data-testid="wave"
            fill="none"
            key={radius}
            opacity={opacity}
            stroke={color}
            strokeLinecap="round"
            strokeWidth={4}
          >
            {[-1, 1].map((side) => (
              <path
                d={`M${60 + side * radius * 0.8} ${18 - radius * 0.42} A${radius} ${radius} 0 0 ${side === 1 ? 1 : 0} ${60 + side * radius * 0.8} ${18 + radius * 0.42}`}
                key={side}
              />
            ))}
          </g>
        ))}
      <g
        className="stroke-text-primary"
        fill="none"
        strokeLinecap="round"
        strokeLinejoin="round"
        strokeWidth={2.5}
      >
        <path d="M60 20 L42 78 M60 20 L78 78 M36 78 H84" />
        <path
          d="M54.4 38 H65.6 L49.2 55 H70.8 L43.9 72 M54.4 38 L70.8 55 M49.2 55 L76.1 72"
          strokeWidth={1.5}
        />
      </g>
      <circle cx={60} cy={18} data-testid="state-light" fill={color} r={5} />
    </svg>
  );
};

// A plain box: its type is not known.
export const OtherEquipment = ({
  equipment: { condition }
}: Props): ReactElement => (
  <svg aria-hidden className="block h-auto w-full" viewBox="0 0 120 84">
    <rect
      fill={hardware.body}
      height={40}
      rx={6}
      stroke={hardware.edge}
      width={88}
      x={16}
      y={22}
    />
    <circle
      cx={32}
      cy={42}
      data-testid="state-light"
      fill={conditionColors[condition]}
      r={6}
    />
    <path
      d="M50 36 H92 M50 48 H80"
      stroke={hardware.outline}
      strokeLinecap="round"
      strokeWidth={4}
    />
    <path
      d="M28 62 V67 M92 62 V67"
      stroke={hardware.outline}
      strokeLinecap="round"
      strokeWidth={5}
    />
  </svg>
);
