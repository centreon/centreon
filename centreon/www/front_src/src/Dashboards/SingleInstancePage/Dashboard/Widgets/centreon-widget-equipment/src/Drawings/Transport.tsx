import type { ReactElement } from 'react';

import type { Condition } from '../models';
import { pickReadings } from '../readings';
import {
  cardboard,
  conditionColors,
  glass,
  hardware,
  machine,
  paper
} from './palette';
import {
  type DrawingProps,
  isSilent,
  Plate,
  range,
  Scene,
  StateLight,
  Text,
  Wheel
} from './Scene';

export const Train = ({ equipment }: DrawingProps): ReactElement => {
  const texts = pickReadings(equipment, ['speed'], 2).map(({ text }) => text);

  return (
    <Scene>
      <path
        className="stroke-text-secondary"
        d="M4 140 H236"
        strokeLinecap="round"
        strokeWidth={4}
      />
      <path
        d="M76 32 L88 16 L100 32 M72 13 H104"
        fill="none"
        stroke={hardware.outline}
        strokeLinecap="round"
        strokeWidth={3}
      />
      <path
        d="M8 32 H170 Q196 34 214 74 Q228 100 226 124 H8 Z"
        fill={paper}
        stroke={hardware.outline}
        strokeWidth={2}
      />
      <path d="M174 44 Q190 50 201 74 H174 Z" fill={glass} />
      {range(4).map((index) => (
        <rect
          fill={glass}
          height={26}
          key={index}
          rx={3}
          width={28}
          x={18 + index * 38}
          y={44}
        />
      ))}
      <path
        d="M9 80 H217 Q224 96 225 108 H9 Z"
        data-testid="state-light"
        fill={conditionColors[equipment.condition]}
      />
      <Text
        anchor="middle"
        color={hardware.recess}
        isBold
        maxWidth={190}
        size={16}
        text={texts.join(', ')}
        x={112}
        y={100}
      />
      <rect fill={hardware.body} height={9} rx={2} width={218} x={8} y={120} />
      {[30, 56, 164, 190].map((x) => (
        <Wheel key={x} radius={9} x={x} y={130} />
      ))}
    </Scene>
  );
};

export const Bus = ({ equipment }: DrawingProps): ReactElement => {
  const [reading] = pickReadings(equipment, ['fuel', 'speed'], 1);

  return (
    <Scene hasFloor>
      <rect
        fill={hardware.body}
        height={112}
        rx={10}
        width={216}
        x={12}
        y={14}
      />
      <Plate reading={reading} width={142} x={22} y={19} />
      {range(4).map((index) => (
        <rect
          fill={glass}
          height={34}
          key={index}
          rx={3}
          width={32}
          x={22 + index * 36}
          y={49}
        />
      ))}
      <path d="M200 44 H228 V88 H200 Z" fill={glass} />
      <rect
        data-testid="state-light"
        fill={conditionColors[equipment.condition]}
        height={8}
        width={216}
        x={12}
        y={96}
      />
      <rect
        fill={hardware.empty}
        height={74}
        rx={3}
        width={28}
        x={167}
        y={44}
      />
      {[171, 183].map((x) => (
        <rect fill={glass} height={60} key={x} rx={1} width={8} x={x} y={49} />
      ))}
      <rect fill={machine} height={9} rx={2} width={7} x={221} y={108} />
      <Wheel radius={16} x={54} y={126} />
      <Wheel radius={16} x={144} y={126} />
    </Scene>
  );
};

export const Plane = ({ equipment }: DrawingProps): ReactElement => {
  const [first, second] = pickReadings(equipment, ['altitude', 'speed'], 2);

  return (
    <Scene>
      <path d="M28 54 L14 12 H34 L60 52 Z" fill={hardware.body} />
      <path
        d="M18 54 Q100 40 178 44 Q224 48 232 70 Q222 86 178 88 H70 Q34 82 18 54 Z"
        fill={paper}
        stroke={hardware.outline}
        strokeWidth={2}
      />
      <path d="M200 51 Q216 55 222 65 H202 Z" fill={glass} />
      {range(9).map((index) => (
        <circle
          cx={74 + index * 14}
          cy={60}
          fill={hardware.usage}
          key={index}
          r={4}
        />
      ))}
      <path
        className="stroke-background-paper"
        d="M106 72 H148 L92 124 H72 Z"
        fill={hardware.body}
      />
      <rect
        fill={hardware.empty}
        height={16}
        rx={8}
        width={34}
        x={124}
        y={90}
      />
      <StateLight equipment={equipment} radius={5} x={27} y={28} />
      <Plate reading={first} width={94} x={142} y={second ? 92 : 104} />
      <Plate reading={second} width={94} x={142} y={120} />
    </Scene>
  );
};

export const Drone = ({ equipment }: DrawingProps): ReactElement => {
  const [first, second] = pickReadings(equipment, ['battery', 'altitude'], 2);

  return (
    <Scene>
      {[42, 198].map((x) => (
        <g key={x}>
          {!isSilent(equipment) && (
            <ellipse
              className="fill-text-secondary"
              cx={x}
              cy={22}
              data-testid="blades"
              opacity={0.45}
              rx={38}
              ry={6}
            />
          )}
          <rect
            fill={hardware.empty}
            height={20}
            rx={2}
            width={8}
            x={x - 4}
            y={22}
          />
        </g>
      ))}
      <path
        d="M42 42 L88 54 M198 42 L152 54"
        stroke={hardware.outline}
        strokeLinecap="round"
        strokeWidth={9}
      />
      <path
        d="M92 82 L76 110 M148 82 L164 110 M62 110 H90 M150 110 H178"
        stroke={hardware.outline}
        strokeLinecap="round"
        strokeWidth={5}
      />
      <path
        d="M76 46 Q78 34 90 34 H150 Q162 34 164 46 L158 78 Q156 86 146 86 H94 Q84 86 82 78 Z"
        fill={hardware.body}
        stroke={hardware.edge}
      />
      <Plate reading={first} width={64} x={88} y={40} />
      <StateLight equipment={equipment} radius={5} x={120} y={75} />
      <circle cx={120} cy={97} fill={hardware.body} r={11} />
      <circle cx={120} cy={97} fill={hardware.usage} r={5} />
      <Plate reading={second} width={96} x={72} y={118} />
    </Scene>
  );
};

export const Forklift = ({ equipment }: DrawingProps): ReactElement => {
  const [reading] = pickReadings(equipment, ['battery'], 1);

  return (
    <Scene hasFloor>
      <g stroke={hardware.outline} strokeLinecap="round">
        <path d="M164 8 V134 M174 8 V134" strokeWidth={5} />
        <path d="M174 134 H228" strokeWidth={6} />
      </g>
      <rect fill={cardboard} height={42} rx={2} width={44} x={182} y={89} />
      <rect fill={paper} height={12} rx={1} width={8} x={200} y={89} />
      <path
        d="M90 70 L102 22 H146 L158 78"
        fill="none"
        stroke={hardware.outline}
        strokeLinejoin="round"
        strokeWidth={7}
      />
      <path
        d="M20 76 Q20 62 34 62 H90 L104 82 H158 V126 H28 Q20 126 20 116 Z"
        fill={machine}
      />
      <Plate reading={reading} width={66} x={30} y={76} />
      <StateLight equipment={equipment} radius={6} x={122} y={13} />
      <Wheel radius={17} x={54} y={125} />
      <Wheel radius={15} x={140} y={127} />
    </Scene>
  );
};

const lamps: Array<{ isLitBy: (condition: Condition) => boolean; y: number }> =
  [
    { isLitBy: (condition) => condition === 'critical', y: 28 },
    {
      isLitBy: (condition) => condition !== 'critical' && condition !== 'ok',
      y: 60
    },
    { isLitBy: (condition) => condition === 'ok', y: 92 }
  ];

// The lamp lit is the state of the host, not the one drivers see.
export const TrafficLight = ({ equipment }: DrawingProps): ReactElement => {
  const [first, second] = pickReadings(equipment, [], 2);
  const { condition } = equipment;
  const left = first ? 66 : 120;

  return (
    <Scene hasFloor>
      <rect
        fill={hardware.outline}
        height={32}
        width={10}
        x={left - 5}
        y={110}
      />
      <rect
        fill={hardware.body}
        height={108}
        rx={12}
        stroke={hardware.edge}
        width={56}
        x={left - 28}
        y={6}
      />
      {lamps.map(({ isLitBy, y }) => (
        <circle
          cx={left}
          cy={y}
          data-testid={isLitBy(condition) ? 'state-light' : undefined}
          fill={
            isLitBy(condition) ? conditionColors[condition] : hardware.recess
          }
          key={y}
          r={13}
        />
      ))}
      <Plate reading={first} width={110} x={112} y={30} />
      <Plate reading={second} width={110} x={112} y={62} />
    </Scene>
  );
};
