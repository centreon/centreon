import type { ReactElement } from 'react';

import { findReading, getMainReadings, pickReadings } from '../readings';
import {
  cardboard,
  conditionColors,
  hardware,
  machine,
  paper
} from './palette';
import {
  type DrawingProps,
  isSilent,
  Plate,
  ReadingsScreen,
  range,
  Scene,
  StateLight
} from './Scene';

export const RobotArm = ({ equipment }: DrawingProps): ReactElement => {
  const [reading] = getMainReadings(equipment, 1);

  return (
    <Scene hasFloor>
      <rect
        fill={hardware.empty}
        height={24}
        rx={4}
        width={38}
        x={46}
        y={102}
      />
      <rect fill={hardware.body} height={18} rx={4} width={66} x={32} y={123} />
      <g fill="none" stroke={machine} strokeLinecap="round">
        <path d="M65 102 L46 56" strokeWidth={17} />
        <path d="M46 56 L120 26" strokeWidth={13} />
        <path d="M120 26 L148 58" strokeWidth={9} />
      </g>
      <circle cx={65} cy={102} fill={hardware.body} r={11} />
      <circle cx={46} cy={56} fill={hardware.body} r={10} />
      <circle cx={120} cy={26} fill={hardware.body} r={8} />
      <StateLight equipment={equipment} radius={5} x={46} y={56} />
      <path
        className="stroke-text-secondary"
        d="M148 58 L152 68 M142 82 V71 H164 V82"
        fill="none"
        strokeLinecap="round"
        strokeLinejoin="round"
        strokeWidth={5}
      />
      <rect fill="#5a6785" height={22} rx={2} width={22} x={142} y={86} />
      <rect
        fill={hardware.body}
        height={33}
        rx={4}
        width={118}
        x={108}
        y={108}
      />
      <Plate reading={reading} width={106} x={114} y={113} />
    </Scene>
  );
};

const boxes = [
  { size: 34, x: 32 },
  { size: 42, x: 98 },
  { size: 30, x: 170 }
];

export const Conveyor = ({ equipment }: DrawingProps): ReactElement => {
  const [reading] = pickReadings(equipment, ['speed'], 1);

  return (
    <Scene hasFloor>
      <path
        d="M42 104 V139 M198 104 V139"
        stroke={hardware.outline}
        strokeLinecap="round"
        strokeWidth={7}
      />
      <rect
        fill={hardware.body}
        height={26}
        rx={13}
        stroke={hardware.edge}
        width={212}
        x={14}
        y={78}
      />
      {range(6).map((index) => (
        <circle
          cx={30 + index * 36}
          cy={91}
          fill={hardware.label}
          key={index}
          r={5}
        />
      ))}
      {boxes.map(({ size, x }) => (
        <g key={x}>
          <rect
            fill={cardboard}
            height={size}
            rx={2}
            width={size}
            x={x}
            y={78 - size}
          />
          <rect
            fill={paper}
            height={10}
            rx={1}
            width={6}
            x={x + size / 2 - 3}
            y={78 - size}
          />
        </g>
      ))}
      {!isSilent(equipment) && (
        <path
          d="M80 18 H156 M146 9 L156 18 L146 27"
          data-testid="flow"
          fill="none"
          stroke={conditionColors[equipment.condition]}
          strokeLinecap="round"
          strokeLinejoin="round"
          strokeWidth={4}
        />
      )}
      <StateLight equipment={equipment} radius={5} x={56} y={124} />
      <Plate reading={reading} width={104} x={68} y={112} />
    </Scene>
  );
};

export const Valve = ({ equipment }: DrawingProps): ReactElement => {
  const opening = findReading(equipment, 'opening');
  const [reading] = pickReadings(equipment, ['opening'], 1);
  const hasFlow = !isSilent(equipment) && opening?.value !== 0;

  return (
    <Scene>
      <path d="M4 110 H236" stroke={hardware.outline} strokeWidth={32} />
      {hasFlow && (
        <path
          d="M4 110 H236"
          data-testid="flow"
          stroke={hardware.usage}
          strokeWidth={18}
        />
      )}
      {[62, 166].map((x) => (
        <rect
          fill={hardware.body}
          height={48}
          key={x}
          rx={2}
          width={12}
          x={x}
          y={86}
        />
      ))}
      <path
        d="M74 88 L120 110 L74 132 Z M166 88 L120 110 L166 132 Z"
        data-testid="state-light"
        fill={conditionColors[equipment.condition]}
      />
      <circle cx={120} cy={110} fill={hardware.body} r={9} />
      <path
        className="stroke-text-secondary"
        d="M120 100 V62"
        strokeWidth={7}
      />
      <path
        d="M66 64 Q66 12 120 12 Q174 12 174 64 Z"
        fill={hardware.body}
        stroke={hardware.edge}
      />
      <Plate height={28} reading={reading} size={16} width={76} x={82} y={28} />
    </Scene>
  );
};

export const Motor = ({ equipment }: DrawingProps): ReactElement => {
  const [first, second] = pickReadings(equipment, ['rotation', 'vibration'], 2);

  return (
    <Scene hasFloor>
      <path
        d="M66 118 L58 139 H90 L86 118 Z M148 118 L144 139 H176 L168 118 Z"
        fill={hardware.empty}
      />
      <rect fill={hardware.label} height={14} rx={2} width={30} x={14} y={68} />
      <rect
        fill={hardware.body}
        height={92}
        rx={12}
        stroke={hardware.edge}
        width={152}
        x={40}
        y={30}
      />
      {range(7).map((index) => (
        <rect
          fill={hardware.empty}
          height={4}
          key={index}
          rx={2}
          width={132}
          x={50}
          y={42 + index * 11}
        />
      ))}
      <rect
        fill={hardware.empty}
        height={74}
        rx={6}
        width={22}
        x={192}
        y={39}
      />
      <rect fill={hardware.empty} height={18} rx={3} width={44} x={94} y={14} />
      <StateLight equipment={equipment} radius={5} x={116} y={23} />
      {!isSilent(equipment) && (
        <path
          d="M14 52 Q26 42 34 54 M34 54 L36 44 M34 54 L24 55"
          data-testid="flow"
          fill="none"
          stroke={conditionColors[equipment.condition]}
          strokeLinecap="round"
          strokeWidth={3}
        />
      )}
      <Plate reading={first} width={100} x={66} y={second ? 48 : 63} />
      <Plate reading={second} width={100} x={66} y={78} />
    </Scene>
  );
};

export const Oven = ({ equipment }: DrawingProps): ReactElement => {
  const [reading] = pickReadings(equipment, ['temperature'], 1);

  return (
    <Scene hasFloor>
      <path
        d="M56 134 V139 M184 134 V139 M170 16 V6"
        stroke={hardware.outline}
        strokeLinecap="round"
        strokeWidth={9}
      />
      <rect
        fill={hardware.body}
        height={122}
        rx={8}
        stroke={hardware.edge}
        width={168}
        x={36}
        y={12}
      />
      <rect
        fill={hardware.recess}
        height={98}
        rx={6}
        width={112}
        x={46}
        y={24}
      />
      {!isSilent(equipment) && (
        <g data-testid="flames">
          <rect fill="#3a1d14" height={86} rx={4} width={100} x={52} y={30} />
          {[74, 98, 122].map((x) => (
            <g key={x}>
              <path
                d={`M${x} 112 Q${x - 12} 96 ${x} 76 Q${x + 3} 90 ${x + 9} 92 Q${x + 13} 104 ${x + 6} 112 Z`}
                fill="#fd9b27"
              />
              <path
                d={`M${x + 1} 112 Q${x - 4} 103 ${x + 2} 95 Q${x + 8} 104 ${x + 4} 112 Z`}
                fill={machine}
              />
            </g>
          ))}
        </g>
      )}
      <Plate height={28} reading={reading} size={17} width={88} x={58} y={36} />
      <rect
        fill={hardware.recess}
        height={24}
        rx={3}
        width={30}
        x={166}
        y={26}
      />
      <StateLight equipment={equipment} radius={5} x={181} y={38} />
      {range(6).map((index) => (
        <rect
          fill={hardware.recess}
          height={4}
          key={index}
          rx={2}
          width={30}
          x={166}
          y={62 + index * 10}
        />
      ))}
    </Scene>
  );
};

export const OperatorPanel = ({ equipment }: DrawingProps): ReactElement => (
  <Scene>
    <rect
      fill={hardware.empty}
      height={136}
      rx={10}
      stroke={hardware.outline}
      width={220}
      x={10}
      y={7}
    />
    <ReadingsScreen
      equipment={equipment}
      height={112}
      readings={getMainReadings(equipment, 3)}
      step={34}
      width={158}
      x={22}
      y={19}
    />
    <StateLight equipment={equipment} radius={10} x={204} y={34} />
    <circle cx={204} cy={66} fill="#5a6785" r={9} />
    <circle cx={204} cy={106} fill={machine} r={15} />
    <circle cx={204} cy={106} fill="#b3261e" r={10} />
  </Scene>
);
