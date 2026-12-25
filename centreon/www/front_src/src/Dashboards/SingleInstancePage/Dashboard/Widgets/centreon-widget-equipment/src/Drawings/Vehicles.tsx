import type { ReactElement } from 'react';

import { findReading, getMainReadings } from '../readings';
import { conditionColors, glass, hardware, paper } from './palette';
import {
  type DrawingProps,
  isSilent,
  ReadingRows,
  Scene,
  StateLight,
  Text,
  Wheel
} from './Scene';

const Signal = ({
  equipment,
  x,
  y
}: DrawingProps & { x: number; y: number }): ReactElement => (
  <g>
    {!isSilent(equipment) &&
      [9, 17].map((radius) => (
        <path
          d={`M${x - radius} ${y - radius * 0.6} A${radius * 1.2} ${radius * 1.2} 0 0 1 ${x + radius} ${y - radius * 0.6}`}
          data-testid="wave"
          fill="none"
          key={radius}
          stroke={conditionColors[equipment.condition]}
          strokeLinecap="round"
          strokeWidth={3}
        />
      ))}
    <StateLight equipment={equipment} x={x} y={y} />
  </g>
);

export const Car = ({ equipment }: DrawingProps): ReactElement => {
  const reading =
    findReading(equipment, 'fuel') ?? getMainReadings(equipment, 1)[0];

  return (
    <Scene hasFloor>
      <path
        d="M20 122 V98 Q22 86 40 84 L66 56 Q72 48 84 48 H146 Q156 48 164 56 L188 82 L212 88 Q222 92 222 102 V122 Q222 126 216 126 H26 Q20 126 20 122 Z"
        fill={hardware.body}
      />
      <path
        d="M56 82 L76 60 Q78 57 84 57 H112 V82 Z M120 57 H146 Q151 57 156 62 L174 82 H120 Z"
        fill={glass}
      />
      <rect fill="#f2c200" height={8} rx={2} width={10} x={211} y={96} />
      <rect fill="#ff4a4a" height={8} rx={2} width={7} x={20} y={98} />
      <Wheel radius={17} x={64} y={126} />
      <Wheel radius={17} x={178} y={126} />
      {reading && (
        <g>
          <rect
            fill={hardware.recess}
            height={24}
            rx={4}
            width={72}
            x={85}
            y={90}
          />
          <Text
            anchor="middle"
            isBold
            maxWidth={66}
            size={14}
            text={reading.text}
            x={121}
            y={107}
          />
        </g>
      )}
      <Signal equipment={equipment} x={120} y={38} />
    </Scene>
  );
};

export const Truck = ({ equipment }: DrawingProps): ReactElement => {
  const temperature = findReading(equipment, 'temperature');
  const readings = [
    ...(temperature ? [temperature] : []),
    ...getMainReadings(equipment, 3).filter(
      ({ source }) => source !== temperature?.source
    )
  ].slice(0, 2);

  return (
    <Scene hasFloor>
      <rect
        fill={hardware.body}
        height={96}
        rx={4}
        stroke={hardware.edge}
        width={150}
        x={8}
        y={22}
      />
      <rect
        fill={hardware.recess}
        height={64}
        rx={3}
        width={134}
        x={16}
        y={30}
      />
      <ReadingRows readings={readings} step={28} width={118} x={24} y={37} />
      <rect
        data-testid="state-light"
        fill={conditionColors[equipment.condition]}
        height={5}
        rx={2}
        width={134}
        x={16}
        y={102}
      />
      <path
        d="M162 118 V46 H192 Q198 46 202 52 L218 78 Q230 80 230 90 V118 Z"
        fill={hardware.empty}
      />
      <path d="M170 54 H190 L206 80 H170 Z" fill={glass} />
      <rect fill="#f2c200" height={9} rx={2} width={8} x={222} y={94} />
      <rect
        fill={hardware.recess}
        height={8}
        rx={2}
        width={222}
        x={8}
        y={116}
      />
      {[36, 66, 196].map((x) => (
        <Wheel key={x} x={x} y={128} />
      ))}
    </Scene>
  );
};

const containerColors = ['#3f6ea8', '#5a6785', '#2f8c88'];
const stacks = [2, 3, 3, 2, 3];

export const Ship = ({ equipment }: DrawingProps): ReactElement => {
  const speed = findReading(equipment, 'speed');
  const fuel = findReading(equipment, 'fuel');
  const known = [speed, fuel].filter((reading) => reading !== undefined);
  const texts = (known.length > 0 ? known : getMainReadings(equipment, 1)).map(
    ({ text }) => text
  );

  return (
    <Scene>
      {stacks.flatMap((height, column) =>
        containerColors.slice(0, height).map((_, row) => (
          <rect
            fill={containerColors[(column + row) % containerColors.length]}
            height={14}
            // biome-ignore lint/suspicious/noArrayIndexKey: a fixed drawing
            key={`${column}-${row}`}
            rx={1}
            width={24}
            x={68 + column * 26}
            y={76 - row * 16}
          />
        ))
      )}
      <path
        d="M42 36 V24"
        stroke={hardware.outline}
        strokeLinecap="round"
        strokeWidth={3}
      />
      <rect
        fill={paper}
        height={54}
        rx={3}
        stroke={hardware.outline}
        strokeWidth={1.5}
        width={34}
        x={26}
        y={36}
      />
      <rect fill={glass} height={9} rx={1} width={24} x={31} y={42} />
      {[58, 70].map((y) => (
        <rect
          fill={hardware.label}
          height={5}
          key={y}
          rx={1}
          width={24}
          x={31}
          y={y}
        />
      ))}
      <Signal equipment={equipment} x={42} y={22} />
      <path d="M12 90 H232 L212 130 H34 Q18 124 12 90 Z" fill={hardware.body} />
      <Text
        anchor="middle"
        isBold
        maxWidth={150}
        size={14}
        text={texts.join(', ')}
        x={120}
        y={114}
      />
      <path
        d="M4 134 q14 -8 28 0 t28 0 t28 0 t28 0 t28 0 t28 0 t28 0 t28 0 h8 V148 H4 Z"
        fill={hardware.usage}
      />
    </Scene>
  );
};
